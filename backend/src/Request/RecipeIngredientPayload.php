<?php

declare(strict_types = 1);

namespace App\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RecipeIngredientPayload
{
    public const int MAX_REQUIRED_COUNT = 10_000;

    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $productId,

        #[Assert\Positive]
        #[Assert\LessThanOrEqual(self::MAX_REQUIRED_COUNT)]
        public int $requiredCount = 1,

        public bool $consumeOnCook = true
    ) {
    }
}
