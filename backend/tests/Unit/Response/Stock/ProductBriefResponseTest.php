<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Response\Stock;

use App\Entity\Product;
use App\Enum\ProductUnit;
use App\Response\Stock\ProductBriefResponse;
use PHPUnit\Framework\TestCase;

final class ProductBriefResponseTest extends TestCase
{
    public function testFromEntityCopiesIdNameAndUnit(): void
    {
        $product = new Product()
            ->setName('Milk')
            ->setUnit(ProductUnit::ML);

        $response = ProductBriefResponse::fromEntity($product);

        static::assertSame($product->getId(), $response->id);
        static::assertSame('Milk', $response->name);
        static::assertSame(ProductUnit::ML, $response->unit);
    }
}
