<?php

declare(strict_types = 1);

namespace App\Request;

use App\Enum\ProductUnit;
use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /products and PUT /products/{uuid}. PUT replaces the whole product,
 * so an omitted field takes its default there too (`unit` → "piece", `barcodes` →
 * keep the current ones only when null).
 */
final readonly class SaveProductRequest
{
    public const int MAX_EXPIRY_DAYS = 3650;

    public const int MAX_MIN_STOCK = 100_000;

    // @mago-ignore lint:excessive-parameter-list
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $name,

        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $categoryId,

        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $defaultLocationId,

        #[Assert\Range(min: 1, max: self::MAX_EXPIRY_DAYS)]
        public ?int $defaultExpiryDays = null,

        #[Assert\Range(min: 0, max: self::MAX_MIN_STOCK)]
        public int $minStock = 0,

        #[Assert\Choice(callback: [ProductUnit::class, 'values'])]
        public string $unit = 'piece',

        public bool $active = true,

        /** @var string[]|null */
        #[Assert\All([
            new Assert\Type('string'),
            new Assert\NotBlank(),
            new Assert\Length(max: 50)
        ])]
        #[Assert\Unique(message: 'Each barcode may be listed only once.')]
        // Documentation only: `string[]` would otherwise be described as "array or
        // object keyed by index". Deserialisation still follows the docblock.
        #[OA\Property(type: 'array', items: new OA\Items(type: 'string'), nullable: true)]
        public ?array $barcodes = null
    ) {
    }
}
