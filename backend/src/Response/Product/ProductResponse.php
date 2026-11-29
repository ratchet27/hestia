<?php

declare(strict_types = 1);

namespace App\Response\Product;

use App\Entity\Product;
use App\Enum\ProductUnit;
use App\Response\Barcode\BarcodeResponse;
use App\Response\Category\CategoryResponse;
use App\Response\Location\LocationResponse;
use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\ObjectMapper\Transform\MapCollection;
use Symfony\Component\Uid\Uuid;

#[Map(source: Product::class)]
final readonly class ProductResponse
{
    /**
     * @param list<BarcodeResponse> $barcodes
     */
    // @mago-ignore lint:excessive-parameter-list
    public function __construct(
        public Uuid $id,
        public string $name,
        public ProductUnit $unit,
        public CategoryResponse $category,
        public LocationResponse $defaultLocation,
        public ?int $defaultExpiryDays,
        public int $minStock,
        public bool $active,
        public \DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
        // MapCollection keeps the collection's keys, and those have gaps once a
        // barcode is removed (the JSON then becomes an object); reindex to a list.
        #[Map(transform: [MapCollection::class, [self::class, 'toList']])]
        public array $barcodes = []
    ) {
    }

    /**
     * @param array<array-key, BarcodeResponse> $barcodes
     *
     * @return list<BarcodeResponse>
     */
    public static function toList(array $barcodes): array
    {
        return array_values($barcodes);
    }
}
