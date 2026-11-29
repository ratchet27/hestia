<?php

declare(strict_types = 1);

namespace App\Request;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final readonly class AddShoppingItemRequest
{
    public const int MAX_AMOUNT = 10_000;

    public function __construct(
        #[Assert\Uuid]
        public ?string $productId = null,

        #[Assert\Length(max: 255)]
        public ?string $customName = null,

        #[Assert\Positive]
        #[Assert\LessThanOrEqual(self::MAX_AMOUNT)]
        public int $amount = 1,

        #[Assert\Length(max: 500)]
        public ?string $note = null
    ) {
    }

    /**
     * An item needs something to display: either a product or a custom name.
     * Without this, `POST /shopping-list {}` used to create a nameless row.
     */
    #[Assert\Callback]
    public function validateHasName(ExecutionContextInterface $context): void
    {
        if ($this->productId !== null || trim((string) $this->customName) !== '') {
            return;
        }

        $context->buildViolation('Either product_id or custom_name is required.')->atPath('customName')->addViolation();
    }
}
