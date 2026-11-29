<?php

declare(strict_types = 1);

namespace App\Repository;

use App\Entity\Product;
use App\Entity\ShoppingListItem;
use App\Enum\ShoppingListSource;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ShoppingListItem>
 */
class ShoppingListItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ShoppingListItem::class);
    }

    /**
     * Find an existing item by product (for upsert logic).
     */
    public function findByProduct(Product $product): ?ShoppingListItem
    {
        // @mago-ignore analysis:mixed-return-statement
        return $this
            ->createQueryBuilder('i')
            ->where('i.product = :product')
            ->setParameter('product', $product)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Insert a new product item unless the product is already listed, atomically
     * (`ON CONFLICT ... DO NOTHING` on shopping_list_product_unique). A plain
     * persist + flush would hit the unique index when a concurrent request lists
     * the product first, and a failed flush closes the EntityManager.
     *
     * The item is not persisted; on true, load the stored row with findByProduct().
     * Only ShoppingListService calls this (see ShoppingListItem's invariants).
     *
     * @return bool false when the product already had an item (nothing was written)
     */
    public function insertUnlessListed(ShoppingListItem $item): bool
    {
        $product = $item->getProduct() ?? throw new \LogicException('Only product items are unique per product.');

        return $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(
                'INSERT INTO shopping_list_items (id, product_id, custom_name, amount, note, source, done, created_at)
             VALUES (:id, :product_id, :custom_name, :amount, :note, :source, :done, :created_at)
             ON CONFLICT (product_id) WHERE product_id IS NOT NULL DO NOTHING',
                [
                    'id' => $item->getId()->toRfc4122(),
                    'product_id' => $product->getId()->toRfc4122(),
                    'custom_name' => $item->getCustomName(),
                    'amount' => $item->getAmount(),
                    'note' => $item->getNote(),
                    'source' => $item->getSource()->value,
                    'done' => $item->isDone(),
                    'created_at' => $item->getCreatedAt()
                ],
                [
                    'amount' => Types::INTEGER,
                    'done' => Types::BOOLEAN,
                    'created_at' => Types::DATETIME_IMMUTABLE
                ]
            ) === 1;
    }

    /**
     * Find an auto-generated item by product (for auto-removal check).
     */
    public function findAutoItemByProduct(Product $product): ?ShoppingListItem
    {
        // @mago-ignore analysis:mixed-return-statement
        return $this
            ->createQueryBuilder('i')
            ->where('i.product = :product')
            ->andWhere('i.source = :source')
            ->setParameter('product', $product)
            ->setParameter('source', ShoppingListSource::AUTO)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find all items ordered by done status, then creation date.
     *
     * @return ShoppingListItem[]
     */
    public function findAllOrdered(): array
    {
        // The response reads the product name per row; fetch-join it.
        // @mago-ignore analysis:mixed-return-statement
        return $this
            ->createQueryBuilder('i')
            ->leftJoin('i.product', 'p')
            ->addSelect('p')
            ->orderBy('i.done', 'ASC')
            ->addOrderBy('i.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Delete all completed items.
     *
     * @return int Number of deleted items
     */
    public function deleteCompleted(): int
    {
        return (int) $this
            ->createQueryBuilder('i')
            ->delete()
            ->where('i.done = :done')
            ->setParameter('done', true)
            ->getQuery()
            ->execute();
    }
}
