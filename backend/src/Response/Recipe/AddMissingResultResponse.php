<?php

declare(strict_types = 1);

namespace App\Response\Recipe;

final readonly class AddMissingResultResponse
{
    public function __construct(
        public int $added
    ) {
    }
}
