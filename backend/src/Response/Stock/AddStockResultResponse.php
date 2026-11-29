<?php

declare(strict_types = 1);

namespace App\Response\Stock;

use App\Entity\StockEntry;

final readonly class AddStockResultResponse
{
    /**
     * @param list<AddedStockEntryResponse> $entries
     */
    public function __construct(
        public int $created,
        public array $entries
    ) {
    }

    /**
     * @param list<StockEntry> $entries
     */
    public static function fromEntities(array $entries): self
    {
        return new self(
            created: count($entries),
            entries: array_map(AddedStockEntryResponse::fromEntity(...), $entries)
        );
    }
}
