<?php

declare(strict_types = 1);

namespace App\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ExpiringStockQuery
{
    public const int MAX_DAYS = 3650;

    public function __construct(
        #[Assert\PositiveOrZero(message: 'Days must be zero or greater.')]
        #[Assert\LessThanOrEqual(self::MAX_DAYS)]
        public int $days = 7
    ) {
    }
}
