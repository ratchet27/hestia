<?php

declare(strict_types = 1);

namespace App\Repository;

use App\Entity\Product;
use App\Entity\StockEntry;
use App\Entity\StockLevel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * @param array{name?: string, category_id?: string, active?: bool} $filters
     * @return Product[]
     */
    public function findByFilters(array $filters): array
    {
        $qb = $this
            ->createQueryBuilder('p')
            ->leftJoin('p.barcodes', 'b')
            ->leftJoin('p.category', 'c')
            ->leftJoin('p.defaultLocation', 'l')
            ->addSelect('b', 'c', 'l')
            ->orderBy('p.name', 'ASC');

        if (isset($filters['name'])) {
            // The value is bound, so this is about semantics, not injection: a
            // literal "%" or "_" in the search must not act as a wildcard.
            // PostgreSQL's default LIKE escape character is the backslash.
            $needle = addcslashes($filters['name'], '%_\\');
            $qb->andWhere('LOWER(p.name) LIKE LOWER(:name)')->setParameter('name', '%' . $needle . '%');
        }

        if (isset($filters['category_id'])) {
            $qb->andWhere('c.id = :categoryId')->setParameter('categoryId', Uuid::fromString($filters['category_id']));
        }

        if (isset($filters['active'])) {
            $qb->andWhere('p.active = :active')->setParameter('active', $filters['active']);
        }

        // @mago-ignore analysis:mixed-return-statement
        return $qb->getQuery()->getResult();
    }

    /**
     * Stock level of every active product, by name, in one query. Starts from the
     * products, so a product without any stock entry is reported with 0 on hand.
     *
     * @return list<StockLevel>
     */
    public function findActiveStockLevels(): array
    {
        return $this->stockLevels($this->stockLevelQuery()->where('p.active = true')->orderBy('p.name', 'ASC'));
    }

    /**
     * Stock level of one product, archived or not (StockLevel decides what that means).
     */
    public function findStockLevel(Uuid $productId): ?StockLevel
    {
        return (
            $this->stockLevels($this->stockLevelQuery()->where('p.id = :id')->setParameter('id', $productId))[0] ?? null
        );
    }

    private function stockLevelQuery(): QueryBuilder
    {
        return $this
            ->createQueryBuilder('p')
            ->select('p AS product', 'COUNT(e.id) AS on_hand', 'MIN(e.bestBefore) AS earliest_expiry')
            ->leftJoin(StockEntry::class, 'e', Join::WITH, 'e.product = p')
            ->groupBy('p.id');
    }

    /** @return list<StockLevel> */
    private function stockLevels(QueryBuilder $query): array
    {
        /** @var list<array{product: Product, on_hand: int|string, earliest_expiry: ?string}> $rows */
        $rows = $query->getQuery()->getResult();

        return array_map(
            static fn(array $row): StockLevel => new StockLevel(
                $row['product'],
                (int) $row['on_hand'],
                $row['earliest_expiry'] !== null ? new \DateTimeImmutable($row['earliest_expiry']) : null
            ),
            $rows
        );
    }

    /**
     * Product count per category, in one query.
     *
     * @return array<string, int> keyed by RFC 4122 category id
     */
    public function countByCategoryGrouped(): array
    {
        return $this->countGroupedBy('p.category');
    }

    /**
     * Product count per default location, in one query.
     *
     * @return array<string, int> keyed by RFC 4122 location id
     */
    public function countByDefaultLocationGrouped(): array
    {
        return $this->countGroupedBy('p.defaultLocation');
    }

    /** @return array<string, int> */
    private function countGroupedBy(string $association): array
    {
        /** @var list<array{group_id: string, quantity: string|int}> $rows */
        $rows = $this
            ->createQueryBuilder('p')
            ->select(sprintf('IDENTITY(%s) as group_id', $association), 'COUNT(p.id) as quantity')
            ->groupBy($association)
            ->getQuery()
            ->getResult();

        return array_column(
            array_map(static fn(array $row): array => ['id' => $row['group_id'], 'n' => (int) $row['quantity']], $rows),
            'n',
            'id'
        );
    }

    /**
     * Whether a product other than $exceptId already has this name. Plain DBAL, so it
     * still works after a failed flush closed the EntityManager.
     */
    public function isNameTakenByAnother(string $name, Uuid $exceptId): bool
    {
        return false !== $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne('SELECT 1 FROM products WHERE name = ? AND id <> ?', [$name, $exceptId->toRfc4122()]);
    }

    public function findOneWithBarcodes(Uuid $id): ?Product
    {
        // @mago-ignore analysis:mixed-return-statement
        return $this
            ->createQueryBuilder('p')
            ->leftJoin('p.barcodes', 'b')
            ->leftJoin('p.category', 'c')
            ->leftJoin('p.defaultLocation', 'l')
            ->addSelect('b', 'c', 'l')
            ->where('p.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
