<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Service;

use App\Entity\Product;
use App\Enum\ShoppingListSource;
use App\Repository\ShoppingListItemRepository;
use App\Request\AddShoppingItemRequest;
use App\Service\ShoppingListService;
use App\Tests\Factory\ProductFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Two writers listing the same product at once: the other one's row lands between
 * ShoppingListService's lookup and its insert. The partial unique index
 * shopping_list_product_unique rejects the second row; the service must turn that
 * into the merged outcome, not a 500, and leave the EntityManager open.
 */
class ShoppingListItemRaceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testAutoReconciliationThatLosesTheRaceKeepsTheWinnersItem(): void
    {
        self::bootKernel();
        $product = ProductFactory::createOne(['minStock' => 3]);
        $this->racingRepository(ShoppingListSource::MANUAL, 7);

        $this->service()->handleStockChange($product->getId());

        $this->assertSingleItem($product, ShoppingListSource::MANUAL, 7);
    }

    public function testManualAddThatLosesTheRaceMergesIntoTheWinnersItem(): void
    {
        self::bootKernel();
        $product = ProductFactory::createOne(['minStock' => 0]);
        $this->racingRepository(ShoppingListSource::AUTO, 2);

        $item = $this->service()->addItem(new AddShoppingItemRequest(
            product_id: $product->getId()->toRfc4122(),
            amount: 5,
            note: 'two packs'
        ));

        static::assertSame(ShoppingListSource::MANUAL, $item->getSource());
        $this->assertSingleItem($product, ShoppingListSource::MANUAL, 5);
    }

    private function service(): ShoppingListService
    {
        return static::getContainer()->get(ShoppingListService::class);
    }

    /**
     * Replace the repository with one whose first findByProduct() commits a competing
     * row for the product (as a concurrent request would) and then reports "none yet".
     */
    private function racingRepository(ShoppingListSource $source, int $amount): void
    {
        $registry = static::getContainer()->get('doctrine');
        $racing = new class($registry, $source, $amount) extends ShoppingListItemRepository {
            private bool $raced = false;

            public function __construct(
                \Doctrine\Persistence\ManagerRegistry $registry,
                private readonly ShoppingListSource $source,
                private readonly int $amount
            ) {
                parent::__construct($registry);
            }

            #[\Override]
            public function findByProduct(Product $product): ?\App\Entity\ShoppingListItem
            {
                if ($this->raced) {
                    return parent::findByProduct($product);
                }

                $this->raced = true;
                $this
                    ->getEntityManager()
                    ->getConnection()
                    ->insert('shopping_list_items', [
                        'id' => Uuid::v7()->toRfc4122(),
                        'product_id' => $product->getId()->toRfc4122(),
                        'amount' => $this->amount,
                        'source' => $this->source->value,
                        'done' => 'false',
                        'created_at' => '2026-01-01 00:00:00'
                    ]);

                return null;
            }
        };

        static::getContainer()->set(ShoppingListItemRepository::class, $racing);
    }

    private function assertSingleItem(Product $product, ShoppingListSource $source, int $amount): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertTrue($em->isOpen(), 'a unique violation must not close the EntityManager');
        $em->clear();

        $rows = $em->getConnection()->fetchAllAssociative('SELECT source, amount FROM shopping_list_items WHERE product_id = ?', [$product
            ->getId()
            ->toRfc4122()]);
        static::assertSame([['source' => $source->value, 'amount' => $amount]], $rows);
    }
}
