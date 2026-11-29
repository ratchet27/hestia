<?php

declare(strict_types = 1);

namespace App\Entity;

/**
 * A product's stock level: units on hand against its minimum, and the earliest
 * best-before among them. Not mapped; ProductRepository reads it from a product
 * and its stock entries in one query.
 *
 * This is the only definition of "below minimum stock". Shopping-list
 * reconciliation (AUTO items) and the stock API (`GET /stocks`: `deficit`,
 * `low_stock`) both go through it.
 */
final readonly class StockLevel
{
    public function __construct(
        public Product $product,
        public int $onHand,
        public ?\DateTimeImmutable $earliestExpiry
    ) {
    }

    /**
     * Units to buy to get back to min_stock. An archived product has no deficit:
     * nothing should nag the household to buy it.
     */
    public function deficit(): int
    {
        if (!$this->product->isActive()) {
            return 0;
        }

        return max(0, $this->product->getMinStock() - $this->onHand);
    }

    public function isLow(): bool
    {
        return $this->deficit() > 0;
    }
}
