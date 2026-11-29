<?php

declare(strict_types = 1);

namespace App\Repository;

use App\Entity\Barcode;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Barcode>
 */
class BarcodeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Barcode::class);
    }

    public function findByCode(string $code): ?Barcode
    {
        // @mago-ignore analysis:mixed-return-statement
        return $this
            ->createQueryBuilder('b')
            ->leftJoin('b.product', 'p')
            ->leftJoin('p.category', 'c')
            ->leftJoin('p.defaultLocation', 'l')
            ->addSelect('p', 'c', 'l')
            ->where('b.barcode = :code')
            ->setParameter('code', $code)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * The first of $codes that belongs to a product other than $exceptId, with that
     * product's name. Plain DBAL, so it still works after a failed flush closed the
     * EntityManager.
     *
     * @param list<string> $codes
     *
     * @return array{barcode: string, productName: string}|null
     */
    public function findOwnedByAnother(array $codes, Uuid $exceptId): ?array
    {
        if ($codes === []) {
            return null;
        }

        /** @var array{barcode: string, product_name: string}|false $row */
        $row = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative(
                'SELECT b.barcode, p.name AS product_name FROM barcodes b JOIN products p ON p.id = b.product_id
                 WHERE b.barcode IN (?) AND b.product_id <> ? ORDER BY b.barcode LIMIT 1',
                [$codes, $exceptId->toRfc4122()],
                [ArrayParameterType::STRING]
            );

        return $row === false ? null : ['barcode' => $row['barcode'], 'productName' => $row['product_name']];
    }
}
