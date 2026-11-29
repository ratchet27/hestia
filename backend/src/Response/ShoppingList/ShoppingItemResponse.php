<?php

declare(strict_types = 1);

namespace App\Response\ShoppingList;

use App\Entity\ShoppingListItem;
use App\Enum\ShoppingListSource;
use Symfony\Component\Uid\Uuid;

// @mago-ignore lint:excessive-parameter-list
final readonly class ShoppingItemResponse
{
    public function __construct(
        public Uuid $id,
        public ?Uuid $productId,
        public string $name,
        public int $amount,
        public ?string $note,
        public ShoppingListSource $source,
        public bool $done,
        public \DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt
    ) {
    }

    public static function fromEntity(ShoppingListItem $item): self
    {
        return new self(
            id: $item->getId(),
            productId: $item->getProduct()?->getId(),
            name: $item->getDisplayName(),
            amount: $item->getAmount(),
            note: $item->getNote(),
            source: $item->getSource(),
            done: $item->isDone(),
            createdAt: $item->getCreatedAt(),
            updatedAt: $item->getUpdatedAt()
        );
    }
}
