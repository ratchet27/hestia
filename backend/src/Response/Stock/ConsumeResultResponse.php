<?php

declare(strict_types = 1);

namespace App\Response\Stock;

use Symfony\Component\Uid\Uuid;

final readonly class ConsumeResultResponse
{
    /**
     * @param list<Uuid> $deletedEntries
     */
    public function __construct(
        public int $consumed,
        public array $deletedEntries,
        public int $remainingAtLocation
    ) {
    }
}
