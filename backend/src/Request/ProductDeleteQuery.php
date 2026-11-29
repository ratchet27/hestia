<?php

declare(strict_types = 1);

namespace App\Request;

/** Query string for DELETE /products/{uuid}. */
final readonly class ProductDeleteQuery
{
    public function __construct(
        /** Delete permanently instead of archiving. */
        public bool $hard = false
    ) {
    }
}
