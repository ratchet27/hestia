<?php

declare(strict_types = 1);

namespace App\Response\ShoppingList;

final readonly class ClearCompletedResultResponse
{
    public function __construct(
        public int $cleared
    ) {
    }
}
