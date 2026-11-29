<?php

declare(strict_types = 1);

namespace App\Request;

/**
 * Query string for GET /stocks.
 */
final readonly class StockSummaryQuery
{
    public function __construct(
        /** Only products below their minimum stock (deficit > 0). */
        public bool $lowStock = false
    ) {
    }
}
