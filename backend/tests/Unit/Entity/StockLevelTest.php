<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Entity;

use App\Entity\Product;
use App\Entity\StockLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StockLevelTest extends TestCase
{
    /** @return iterable<string, array{int, int, int}> min_stock, on hand, expected deficit */
    public static function levels(): iterable
    {
        yield 'no stock at all' => [2, 0, 2];
        yield 'one below' => [3, 2, 1];
        yield 'at minimum' => [3, 3, 0];
        yield 'above minimum' => [3, 5, 0];
        yield 'no minimum' => [0, 0, 0];
    }

    #[DataProvider('levels')]
    public function testDeficitIsWhatIsMissingToReachMinStock(int $minStock, int $onHand, int $deficit): void
    {
        $level = new StockLevel(new Product()->setMinStock($minStock), $onHand, null);

        static::assertSame($deficit, $level->deficit());
        static::assertSame($deficit > 0, $level->isLow());
    }

    public function testArchivedProductIsNeverLow(): void
    {
        $product = new Product()->setMinStock(5);
        $product->deactivate();

        $level = new StockLevel($product, 0, null);

        static::assertSame(0, $level->deficit());
        static::assertFalse($level->isLow());
    }
}
