<?php

declare(strict_types = 1);

namespace App\Response\Recipe;

use Symfony\Component\Uid\Uuid;

// @mago-ignore lint:excessive-parameter-list
final readonly class RecipeIngredientResponse
{
    public function __construct(
        public Uuid $id,
        public Uuid $productId,
        public string $productName,
        public int $requiredCount,
        public bool $consumeOnCook,
        public int $inStock,
        public bool $hasEnough,
        public int $shortfall,
        public bool $productInactive
    ) {
    }
}
