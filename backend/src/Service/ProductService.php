<?php

declare(strict_types = 1);

namespace App\Service;

use App\Entity\Barcode;
use App\Entity\Product;
use App\Exception\Barcode\BarcodeAlreadyExistsException;
use App\Exception\Reference\InvalidCategoryReferenceException;
use App\Exception\Reference\InvalidLocationReferenceException;
use App\Exception\ApiException;
use App\Exception\Product\ProductInUseException;
use App\Exception\Product\ProductNameTakenException;
use App\Exception\Product\ProductNotFoundException;
use App\Message\StockChangedMessage;
use App\Repository\BarcodeRepository;
use App\Repository\CategoryRepository;
use App\Repository\LocationRepository;
use App\Repository\ProductRepository;
use App\Repository\RecipeRepository;
use App\Repository\StockEntryRepository;
use App\Request\SaveProductRequest;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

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
        private readonly MessageBusInterface $messageBus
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

    public function createProduct(SaveProductRequest $request): Product
    {
        $product = new Product();
        $this->applyRequest($product, $request);
        $this->em->persist($product);
        $this->flush($product);

        // A new product with min_stock and no stock is already short: reconcile now,
        // not on its first stock change.
        $this->messageBus->dispatch(new StockChangedMessage($product->getId()));

        return $product;
    }

    public function updateProduct(Uuid $id, SaveProductRequest $request): Product
    {
        $product = $this->getProduct($id);
        $oldMinStock = $product->getMinStock();
        $wasActive = $product->isActive();

        $this->applyRequest($product, $request);
        $this->flush($product);

        // Reconcile the shopping list when the deficit inputs change: minStock, or
        // active (an archived product must not keep an AUTO item on the list).
        if ($request->minStock !== $oldMinStock || $request->active !== $wasActive) {
            $this->messageBus->dispatch(new StockChangedMessage($id));
        }

        return $product;
    }

    /** POST and PUT share it: PUT replaces every field, as POST sets it. */
    private function applyRequest(Product $product, SaveProductRequest $request): void
    {
        $categoryId = Uuid::fromString($request->categoryId);
        $category = $this->categoryRepository->find($categoryId) ?? throw new InvalidCategoryReferenceException(
            $categoryId
        );

        $locationId = Uuid::fromString($request->defaultLocationId);
        $location = $this->locationRepository->find($locationId) ?? throw new InvalidLocationReferenceException(
            $locationId
        );

        $product->setName($request->name);
        $product->setCategory($category);
        $product->setDefaultLocation($location);
        $product->setDefaultExpiryDays($request->defaultExpiryDays);
        $product->setMinStock($request->minStock);
        $product->setUnit($request->unit);
        $request->active ? $product->activate() : $product->deactivate();

        if ($request->barcodes !== null) {
            $this->syncBarcodes($product, $request->barcodes);
        }
    }

    /**
     * The name and barcode unique constraints decide; on a violation, find out which
     * one this product hit (through DBAL: the failed flush closed the EntityManager).
     */
    private function flush(Product $product): void
    {
        UniqueConstraint::flushOr($this->em, function () use ($product): ?ApiException {
            if ($this->productRepository->isNameTakenByAnother($product->getName(), $product->getId())) {
                return new ProductNameTakenException($product->getName());
            }

            $codes = array_map(static fn(Barcode $b): string => $b->getBarcode(), $product->getBarcodes()->toArray());
            $owner = $this->barcodeRepository->findOwnedByAnother(array_values($codes), $product->getId());

            return $owner !== null ? new BarcodeAlreadyExistsException($owner['barcode'], $owner['productName']) : null;
        });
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

            // A code owned by another product fails the barcodes unique constraint at
            // flush and becomes BARCODE_ALREADY_EXISTS there (see flush()).
            $barcode = new Barcode();
            $barcode->setBarcode($code);
            $product->addBarcode($barcode);
        }
    }
}
