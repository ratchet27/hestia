<?php

declare(strict_types = 1);

namespace App\Request;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateProductRequest
{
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

        #[Assert\Range(min: 1, max: 3650)]
        public ?int $defaultExpiryDays = null,

        #[Assert\Range(min: 0, max: 100_000)]
        public int $minStock = 0,

        #[Assert\Length(max: 50)]
        public string $unit = 'piece',

        public bool $active = true,

        /** @var string[]|null */
        #[Assert\All([
            new Assert\Type('string'),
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
