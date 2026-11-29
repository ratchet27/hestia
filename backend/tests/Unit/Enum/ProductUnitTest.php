<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Enum;

use App\Enum\ProductUnit;
use PHPUnit\Framework\TestCase;

final class ProductUnitTest extends TestCase
{
    /** The codes are stored and are the wire contract; renaming one needs a data migration. */
    public function testValuesAreTheStoredCodesInDeclarationOrder(): void
    {
        static::assertSame(['piece', 'kg', 'g', 'l', 'ml', 'pack'], ProductUnit::values());
    }
}
