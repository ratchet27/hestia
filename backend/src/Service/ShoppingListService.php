<?php

declare(strict_types = 1);

namespace App\Service;

use App\Entity\Product;
use App\Entity\ShoppingListItem;
use App\Enum\ShoppingListSource;
use App\Exception\Reference\InvalidProductReferenceException;
use App\Exception\ShoppingList\ShoppingListItemNotFoundException;
use App\Repository\ProductRepository;
use App\Repository\ShoppingListItemRepository;
use App\Repository\StockEntryRepository;
use App\Request\AddShoppingItemRequest;
use App\Request\UpdateShoppingItemRequest;
use App\Response\ShoppingList\ClearCompletedResultResponse;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

// @mago-ignore lint:cyclomatic-complexity
readonly class ShoppingListService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ShoppingListItemRepository $shoppingListItemRepository,
        private ProductRepository $productRepository,
        private StockEntryRepository $stockEntryRepository
    ) {
    }

    /**
     * Reconcile the shopping list against a product's current stock level.
     *
     * Re-queries the live stock count (does not trust any caller-supplied quantity),
     * so it is idempotent and order-independent.
     */
    public function handleStockChange(Uuid $productId): void
    {
        $product = $this->productRepository->find($productId);
        if ($product === null) {
            return;
        }

        // An archived product has no deficit: nothing should nag the household to
        // buy it, so any AUTO item it left behind is removed. MANUAL items are kept.
        if (!$product->isActive()) {
            $this->removeAutoItem($product);

            return;
        }

        $currentStock = $this->stockEntryRepository->countByProduct($productId);
        // When minStock=0, deficit is 0, which removes any stale auto item below.
        $deficit = max(0, $product->getMinStock() - $currentStock);

        if ($deficit > 0) {
            $this->upsertAutoItem($product, $deficit);

            return;
        }

        $this->removeAutoItem($product);
    }

    /**
     * Add or update an auto-generated shopping list item.
     * Amount tracks current deficit (updates both up and down).
     */
    private function upsertAutoItem(Product $product, int $deficit): void
    {
        $existing = $this->shoppingListItemRepository->findByProduct($product);

        if ($existing !== null) {
            // If it's not an auto item (manual/recipe), don't touch it
            if (!$existing->isAuto()) {
                return;
            }

            // Update amount to current deficit
            if ($deficit !== $existing->getAmount()) {
                $existing->setAmount($deficit);
                $this->entityManager->flush();
            }

            return;
        }

        // Create new auto item
        $item = new ShoppingListItem();
        $item->setProduct($product);
        $item->setAmount($deficit);
        $item->setSource(ShoppingListSource::AUTO);

        $this->entityManager->persist($item);
        $this->entityManager->flush();
    }

    /**
     * Remove an auto-generated item when stock is sufficient.
     * Only removes items with source=auto.
     */
    private function removeAutoItem(Product $product): void
    {
        $item = $this->shoppingListItemRepository->findAutoItemByProduct($product);
        if ($item === null) {
            return;
        }

        $this->entityManager->remove($item);
        $this->entityManager->flush();
    }

    /**
     * Add a manual item to the shopping list.
     * If product already exists, converts to manual and uses max(existing, new) for amount.
     */
    public function addItem(AddShoppingItemRequest $request): ShoppingListItem
    {
        $product = null;
        if ($request->product_id !== null) {
            $productId = Uuid::fromString($request->product_id);
            $product = $this->productRepository->find($productId) ?? throw new InvalidProductReferenceException(
                $productId
            );
        }

        // Check for existing item with same product
        if ($product !== null) {
            $existing = $this->shoppingListItemRepository->findByProduct($product);
            if ($existing !== null) {
                $existing->setAmount(max($existing->getAmount(), $request->amount))->claimManual();
                if ($request->note !== null) {
                    $existing->setNote($request->note);
                }

                $this->entityManager->flush();

                return $existing;
            }
        }

        // Create new item
        $item = new ShoppingListItem();
        $item->setProduct($product);
        $item->setCustomName($request->custom_name);
        $item->setAmount($request->amount);
        $item->setNote($request->note);
        // @infection-ignore-all: Equivalent mutant - entity property defaults to MANUAL
        $item->setSource(ShoppingListSource::MANUAL);

        $this->entityManager->persist($item);
        $this->entityManager->flush();

        return $item;
    }

    /**
     * Update an existing shopping list item.
     * Amount edits go through ShoppingListItem::reviseAmount, which flips an
     * AUTO item to MANUAL on a real change.
     */
    public function updateItem(Uuid $id, UpdateShoppingItemRequest $request): ShoppingListItem
    {
        $item = $this->shoppingListItemRepository->find($id);
        if ($item === null) {
            throw new ShoppingListItemNotFoundException($id);
        }

        if ($request->amount !== null) {
            $item->reviseAmount($request->amount);
        }

        if ($request->note !== null) {
            $item->setNote($request->note);
        }

        if ($request->done !== null) {
            $item->setDone($request->done);
        }

        $this->entityManager->flush();

        return $item;
    }

    /**
     * Delete a shopping list item.
     */
    public function deleteItem(Uuid $id): void
    {
        $item = $this->shoppingListItemRepository->find($id);
        if ($item === null) {
            throw new ShoppingListItemNotFoundException($id);
        }

        $this->entityManager->remove($item);
        $this->entityManager->flush();
    }

    /**
     * Get all shopping list items.
     *
     * @return ShoppingListItem[]
     */
    public function getAll(): array
    {
        return $this->shoppingListItemRepository->findAllOrdered();
    }

    /**
     * Get a single shopping list item.
     */
    public function getItem(Uuid $id): ShoppingListItem
    {
        $item = $this->shoppingListItemRepository->find($id);
        if ($item === null) {
            throw new ShoppingListItemNotFoundException($id);
        }

        return $item;
    }

    /**
     * Clear all completed items.
     */
    public function clearCompleted(): ClearCompletedResultResponse
    {
        return new ClearCompletedResultResponse(cleared: $this->shoppingListItemRepository->deleteCompleted());
    }
}
