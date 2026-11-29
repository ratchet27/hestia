<?php

declare(strict_types = 1);

namespace App\Response\Stock;

use OpenApi\Attributes as OA;

/**
 * A product's stock level (App\Entity\StockLevel) with its location breakdown.
 */
// @mago-ignore lint:excessive-parameter-list
final readonly class ProductSummaryResponse
{
    /**
     * @param list<LocationQuantityResponse> $locations
     */
    public function __construct(
        public ProductBriefResponse $product,
        #[OA\Property(description: 'Units on hand across all locations (0 when the product has no stock).')]
        public int $total_quantity,
        public int $min_stock,
        #[OA\Property(description: 'Units missing to reach min_stock; greater than 0 means the product is low.')]
        public int $deficit,
        #[OA\Property(format: 'date')]
        public ?string $earliest_expiry,
        public array $locations
    ) {
    }
}
