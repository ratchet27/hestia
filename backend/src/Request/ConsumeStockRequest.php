<?php

declare(strict_types = 1);

namespace App\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ConsumeStockRequest
{
    public const int MAX_QUANTITY = 10_000;

    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $productId,

        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $locationId,

        #[Assert\Positive]
        #[Assert\LessThanOrEqual(self::MAX_QUANTITY)]
        public int $quantity = 1
    ) {
    }
}
