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
        private ProductRepository $productRepository
    ) {
    }

    /**
     * Reconcile the shopping list against a product's current stock level.
     *
     * Re-queries the live stock level (does not trust any caller-supplied quantity),
     * so it is idempotent and order-independent.
     */
    public function handleStockChange(Uuid $productId): void
    {
        $level = $this->productRepository->findStockLevel($productId);
        if ($level === null) {
            return;
        }

        // Not low (stock at/above min_stock, min_stock 0, or archived): any AUTO item
        // goes. MANUAL and RECIPE items belong to the household and stay.
        if (!$level->isLow()) {
            $this->removeAutoItem($level->product);

            return;
        }

        $deficit = $level->deficit();
        // An existing AUTO item tracks the deficit both ways; a MANUAL or RECIPE item is left alone.
        $this->listProduct($level->product, ShoppingListSource::AUTO, $deficit, null, static function (
            ShoppingListItem $item
        ) use ($deficit): void {
            if ($item->isAuto()) {
                $item->setAmount($deficit);
            }
        });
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
        if ($request->product_id === null) {
            return $this->addCustomItem($request);
        }

        $productId = Uuid::fromString($request->product_id);
        $product = $this->productRepository->find($productId) ?? throw new InvalidProductReferenceException($productId);

        return $this->listProduct(
            $product,
            ShoppingListSource::MANUAL,
            $request->amount,
            $request->note,
            static function (
                ShoppingListItem $item
            ) use ($request): void {
                $item->setAmount(max($item->getAmount(), $request->amount))->claimManual();
                if ($request->note !== null) {
                    $item->setNote($request->note);
                }
            }
        );
    }

    /**
     * An item without a product (custom_name only): not unique, so a plain insert.
     */
    private function addCustomItem(AddShoppingItemRequest $request): ShoppingListItem
    {
        $item = new ShoppingListItem();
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
     * Put a recipe's shortfall for a product on the list (ShoppingListItem::coverRecipeShortfall).
     *
     * @return bool whether the list changed: a new item, or an existing one raised
     */
    public function addRecipeShortfall(Product $product, int $shortfall): bool
    {
        $changed = true;
        $this->listProduct($product, ShoppingListSource::RECIPE, $shortfall, null, static function (
            ShoppingListItem $item
        ) use ($shortfall, &$changed): void {
            $changed = $item->coverRecipeShortfall($shortfall);
        });

        return $changed;
    }

    /**
     * The one get-or-create path for a product's item (one item per product, see
     * ShoppingListItem). Creates the item from $source/$amount/$note when the
     * product is not listed yet, otherwise applies $merge to the existing item.
     *
     * A concurrent request may list the product between the lookup and the insert;
     * the insert then does nothing (no unique-violation 500, EntityManager stays
     * open) and the winner's item is re-read and merged into, exactly as if it had
     * been found first.
     *
     * @param \Closure(ShoppingListItem): void $merge
     */
    private function listProduct(
        Product $product,
        ShoppingListSource $source,
        int $amount,
        ?string $note,
        \Closure $merge
    ): ShoppingListItem {
        $existing = $this->shoppingListItemRepository->findByProduct($product);

        if ($existing === null) {
            $new = new ShoppingListItem();
            $new->setProduct($product);
            $new->setAmount($amount);
            $new->setNote($note);
            $new->setSource($source);

            $inserted = $this->shoppingListItemRepository->insertUnlessListed($new);
            $existing = $this->shoppingListItemRepository->findByProduct($product) ?? throw new \LogicException(
                'A listed product has an item.'
            );
            if ($inserted) {
                return $existing;
            }
        }

        $merge($existing);
        $this->entityManager->flush();

        return $existing;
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
