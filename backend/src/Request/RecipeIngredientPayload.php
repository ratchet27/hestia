<?php

declare(strict_types = 1);

namespace App\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RecipeIngredientPayload
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $productId,

        #[Assert\Positive]
        public int $requiredCount = 1,

        public bool $consumeOnCook = true
    ) {
    }
}
