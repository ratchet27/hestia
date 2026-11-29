<?php

declare(strict_types = 1);

namespace App\Response\Stock;

use OpenApi\Attributes as OA;
use App\Entity\StockEntry;
use App\Response\Location\LocationResponse;
use Symfony\Component\Uid\Uuid;

// @mago-ignore lint:excessive-parameter-list
final readonly class StockEntryResponse
{
    public function __construct(
        public Uuid $id,
        public ProductBriefResponse $product,
        public LocationResponse $location,
        #[OA\Property(format: 'date')]
        public ?string $bestBefore,
        public \DateTimeImmutable $createdAt,
        public ?int $daysUntilExpiry
    ) {
    }

    public static function fromEntity(StockEntry $entry, ?int $daysUntilExpiry): self
    {
        return new self(
            id: $entry->getId(),
            product: ProductBriefResponse::fromEntity($entry->getProduct()),
            location: new LocationResponse(id: $entry->getLocation()->getId(), name: $entry->getLocation()->getName()),
            bestBefore: $entry->getBestBefore()?->format('Y-m-d'),
            createdAt: $entry->getCreatedAt(),
            daysUntilExpiry: $daysUntilExpiry
        );
    }
}
