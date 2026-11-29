<?php

declare(strict_types = 1);

namespace App\Service;

use App\Entity\Barcode;
use App\Entity\Product;
use App\Exception\Barcode\BarcodeAlreadyExistsException;
use App\Exception\Reference\InvalidCategoryReferenceException;
use App\Exception\Reference\InvalidLocationReferenceException;
use App\Exception\Product\ProductInUseException;
use App\Exception\Product\ProductNotFoundException;
use App\Message\StockChangedMessage;
use App\Repository\BarcodeRepository;
use App\Repository\CategoryRepository;
use App\Repository\LocationRepository;
use App\Repository\ProductRepository;
use App\Repository\RecipeRepository;
use App\Repository\StockEntryRepository;
use App\Request\CreateProductRequest;
use App\Request\UpdateProductRequest;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

// @mago-ignore lint:cyclomatic-complexity
// @mago-ignore lint:kan-defect
class ProductService
{
    // @mago-ignore lint:excessive-parameter-list
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ProductRepository $productRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly LocationRepository $locationRepository,
        private readonly BarcodeRepository $barcodeRepository,
        private readonly StockEntryRepository $stockEntryRepository,
        private readonly RecipeRepository $recipeRepository,
        private readonly MessageBusInterface $messageBus,
        private readonly ValidatorInterface $validator
    ) {
    }

    /**
     * @param array{name?: string, category_id?: string, active?: bool} $filters
     * @return Product[]
     */
    public function listProducts(array $filters): array
    {
        return $this->productRepository->findByFilters($filters);
    }

    public function getProduct(Uuid $id): Product
    {
        $product = $this->productRepository->findOneWithBarcodes($id);

        if ($product === null) {
            throw new ProductNotFoundException($id);
        }

        return $product;
    }

    public function createProduct(CreateProductRequest $request): Product
    {
        $categoryId = Uuid::fromString($request->categoryId);
        $category = $this->categoryRepository->find($categoryId);
        if ($category === null) {
            throw new InvalidCategoryReferenceException($categoryId);
        }

        $locationId = Uuid::fromString($request->defaultLocationId);
        $location = $this->locationRepository->find($locationId);
        if ($location === null) {
            throw new InvalidLocationReferenceException($locationId);
        }

        $product = new Product();
        $product->setName($request->name);
        $product->setCategory($category);
        $product->setDefaultLocation($location);
        $product->setDefaultExpiryDays($request->defaultExpiryDays);
        $product->setMinStock($request->minStock);
        $product->setUnit($request->unit);

        $request->active ? $product->activate() : $product->deactivate();

        $errors = $this->validator->validate($product);
        if (count($errors) > 0) {
            throw new ValidationFailedException($product, $errors);
        }

        $this->em->persist($product);

        if ($request->barcodes !== null) {
            $this->syncBarcodes($product, $request->barcodes);
        }

        $this->em->flush();

        // A new product with min_stock and no stock is already short: reconcile now,
        // not on its first stock change.
        $this->messageBus->dispatch(new StockChangedMessage($product->getId()));

        return $product;
    }

    public function updateProduct(Uuid $id, UpdateProductRequest $request): Product
    {
        $product = $this->getProduct($id);
        $oldMinStock = $product->getMinStock();
        $wasActive = $product->isActive();

        $categoryId = Uuid::fromString($request->categoryId);
        $category = $this->categoryRepository->find($categoryId);
        if ($category === null) {
            throw new InvalidCategoryReferenceException($categoryId);
        }

        $locationId = Uuid::fromString($request->defaultLocationId);
        $location = $this->locationRepository->find($locationId);
        if ($location === null) {
            throw new InvalidLocationReferenceException($locationId);
        }

        $product->setName($request->name);
        $product->setCategory($category);
        $product->setDefaultLocation($location);
        $product->setDefaultExpiryDays($request->defaultExpiryDays);
        $product->setMinStock($request->minStock);

        if ($request->unit !== null) {
            $product->setUnit($request->unit);
        }

        $request->active ? $product->activate() : $product->deactivate();

        $errors = $this->validator->validate($product);
        if (count($errors) > 0) {
            throw new ValidationFailedException($product, $errors);
        }

        if ($request->barcodes !== null) {
            $this->syncBarcodes($product, $request->barcodes);
        }

        $this->em->flush();

        // Reconcile the shopping list when the deficit inputs change: minStock, or
        // active (an archived product must not keep an AUTO item on the list).
        if ($request->minStock !== $oldMinStock || $request->active !== $wasActive) {
            $this->messageBus->dispatch(new StockChangedMessage($id));
        }

        return $product;
    }

    public function softDelete(Uuid $id): void
    {
        $product = $this->getProduct($id);
        $product->deactivate();

        $this->em->flush();

        // Archived products reconcile to "no deficit", which drops their AUTO item.
        $this->messageBus->dispatch(new StockChangedMessage($id));
    }

    public function hardDelete(Uuid $id): void
    {
        $product = $this->getProduct($id);

        if ($this->recipeRepository->countUsingProduct($product) > 0) {
            throw new ProductInUseException($id, 'a recipe');
        }

        // stock_entries.product_id has no ON DELETE clause; without this guard the
        // FK violation surfaces as an opaque 500 instead of a 409.
        if ($this->stockEntryRepository->countByProduct($id) > 0) {
            throw new ProductInUseException($id, 'stock entries');
        }

        $this->em->remove($product);
        $this->em->flush();
    }

    /** @param string[] $newBarcodes */
    private function syncBarcodes(Product $product, array $newBarcodes): void
    {
        // The DTO rejects duplicates with Assert\Unique; this keeps the method safe
        // for any future caller that bypasses request validation.
        $newBarcodes = array_values(array_unique($newBarcodes));

        // Get existing barcode strings
        $existingBarcodes = $product->getBarcodes()->toArray();
        $existingCodes = array_map(static fn(Barcode $b): string => $b->getBarcode(), $existingBarcodes);

        // Remove barcodes not in the new array
        // Note: orphanRemoval=true on Product->barcodes handles DB deletion automatically
        foreach ($existingBarcodes as $barcode) {
            $code = $barcode->getBarcode();
            if (in_array($code, $newBarcodes, true)) {
                continue;
            }

            $product->removeBarcode($barcode);
        }

        // Add new barcodes
        foreach ($newBarcodes as $code) {
            if (in_array($code, $existingCodes, true)) {
                continue;
            }

            // Check if barcode exists for another product
            $existing = $this->barcodeRepository->findByCode($code);
            if ($existing !== null && $existing->getProduct()->getId() !== $product->getId()) {
                throw new BarcodeAlreadyExistsException($code, $existing->getProduct()->getName());
            }

            $barcode = new Barcode();
            $barcode->setBarcode($code);
            $product->addBarcode($barcode);
        }
    }
}
