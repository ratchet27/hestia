<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Service;

use App\Tests\Factory\LocationFactory;
use App\Tests\Factory\ProductFactory;
use App\Tests\Factory\StockEntryFactory;
use App\Repository\StockEntryRepository;
use App\Service\StockEntryService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class StockEntryConsumeAcrossLocationsTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testConsumesAcrossLocationsEarliestExpiryFirst(): void
    {
        self::bootKernel();
        $service = self::getContainer()->get(StockEntryService::class);
        $repo = self::getContainer()->get(StockEntryRepository::class);

        $product = ProductFactory::createOne();
        $fridge = LocationFactory::createOne(['name' => 'Fridge']);
        $pantry = LocationFactory::createOne(['name' => 'Pantry']);

        StockEntryFactory::createOne([
            'product' => $product,
            'location' => $fridge,
            'bestBefore' => new \DateTimeImmutable('2026-12-01')
        ]);
        $earliest = StockEntryFactory::createOne([
            'product' => $product,
            'location' => $pantry,
            'bestBefore' => new \DateTimeImmutable('2026-06-10')
        ]);

        $service->consumeAcrossLocations([$product->getId()->toRfc4122() => 1]);

        static::assertNull($repo->find($earliest->getId()));
        static::assertSame(1, $repo->countByProduct($product->getId()));
    }

    public function testThrowsWhenInsufficientTotalStock(): void
    {
        self::bootKernel();
        $service = self::getContainer()->get(StockEntryService::class);
        $product = ProductFactory::createOne();
        StockEntryFactory::createOne(['product' => $product]);

        $this->expectException(\App\Exception\Stock\InsufficientStockException::class);
        $service->consumeAcrossLocations([$product->getId()->toRfc4122() => 2]);
    }

    public function testInsufficientStockAcrossLocationsReportsTheTotalNotALocation(): void
    {
        self::bootKernel();
        $service = self::getContainer()->get(StockEntryService::class);
        $product = ProductFactory::createOne();
        StockEntryFactory::createOne(['product' => $product, 'location' => LocationFactory::createOne()]);
        StockEntryFactory::createOne(['product' => $product, 'location' => LocationFactory::createOne()]);

        try {
            $service->consumeAcrossLocations([$product->getId()->toRfc4122() => 3]);
            static::fail('expected InsufficientStockException');
        } catch (\App\Exception\Stock\InsufficientStockException $insufficientStockException) {
            $problem = $insufficientStockException->problem->jsonSerialize();
            static::assertSame(['requested' => 3, 'available' => 2], [
                'requested' => $problem['requested'],
                'available' => $problem['available']
            ]);
            static::assertSame('Cannot consume 3 units, only 2 available across all locations', $problem['detail']);
        }
    }

    public function testOneShortProductRollsBackTheWholeConsumption(): void
    {
        self::bootKernel();
        $service = self::getContainer()->get(StockEntryService::class);
        $repo = self::getContainer()->get(StockEntryRepository::class);
        $enough = ProductFactory::createOne();
        $short = ProductFactory::createOne();
        StockEntryFactory::createMany(2, ['product' => $enough]);
        StockEntryFactory::createOne(['product' => $short]);

        $thrown = null;
        try {
            $service->consumeAcrossLocations([
                $enough->getId()->toRfc4122() => 2,
                $short->getId()->toRfc4122() => 2
            ]);
        } catch (\App\Exception\Stock\InsufficientStockException $insufficientStockException) {
            $thrown = $insufficientStockException;
        }

        static::assertNotNull($thrown);

        self::getContainer()
            ->get(\Doctrine\ORM\EntityManagerInterface::class)
            ->clear();
        static::assertSame(2, $repo->countByProduct($enough->getId()));
        static::assertSame(1, $repo->countByProduct($short->getId()));
    }

    public function testReconcilesEveryConsumedProductAfterCommit(): void
    {
        self::bootKernel();
        $service = self::getContainer()->get(StockEntryService::class);
        $items = self::getContainer()->get(\App\Repository\ShoppingListItemRepository::class);
        $milk = ProductFactory::createOne(['minStock' => 2]);
        $eggs = ProductFactory::createOne(['minStock' => 3]);
        StockEntryFactory::createMany(2, ['product' => $milk]);
        StockEntryFactory::createMany(3, ['product' => $eggs]);

        $service->consumeAcrossLocations([$milk->getId()->toRfc4122() => 1, $eggs->getId()->toRfc4122() => 3]);

        static::assertSame(1, $items->findByProduct($milk)?->getAmount());
        static::assertSame(3, $items->findByProduct($eggs)?->getAmount());
    }
}
