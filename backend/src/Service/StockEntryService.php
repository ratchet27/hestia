<?php

declare(strict_types = 1);

namespace App\Service;

use App\Entity\StockEntry;
use App\Entity\StockLevel;
use App\Exception\Reference\InvalidLocationReferenceException;
use App\Exception\Product\ProductNotActiveException;
use App\Exception\Reference\InvalidProductReferenceException;
use App\Exception\Stock\InsufficientStockException;
use App\Exception\Stock\StockEntryNotFoundException;
use App\Repository\LocationRepository;
use App\Repository\ProductRepository;
use App\Repository\StockEntryRepository;
use App\Request\AddStockRequest;
use App\Request\ConsumeStockRequest;
use App\Request\StockSummaryQuery;
use App\Request\UpdateStockEntryRequest;
use App\Response\Stock\ConsumeResultResponse;
use App\Response\Stock\ExpiringEntryResponse;
use App\Response\Stock\LocationQuantityResponse;
use App\Response\Stock\ProductBriefResponse;
use App\Response\Stock\ProductSummaryResponse;
use App\Response\Stock\StockEntryResponse;
use App\Message\StockChangedMessage;
use App\Service\Time\HouseholdCalendar;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

// @mago-ignore lint:cyclomatic-complexity
// @mago-ignore lint:kan-defect
class StockEntryService
{
    // @mago-ignore lint:excessive-parameter-list
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly StockEntryRepository $stockEntryRepository,
        private readonly ProductRepository $productRepository,
        private readonly LocationRepository $locationRepository,
        private readonly MessageBusInterface $messageBus,
        private readonly HouseholdCalendar $householdCalendar
    ) {
    }

    /**
     * Add stock entries (creates N entries for quantity N).
     *
     * @return list<StockEntry>
     */
    public function addStock(AddStockRequest $request): array
    {
        $productId = Uuid::fromString($request->productId);
        $locationId = Uuid::fromString($request->locationId);

        $product = $this->productRepository->find($productId);
        if ($product === null) {
            throw new InvalidProductReferenceException($productId);
        }

        if (!$product->isActive()) {
            throw new ProductNotActiveException($productId);
        }

        $location = $this->locationRepository->find($locationId);
        if ($location === null) {
            throw new InvalidLocationReferenceException($locationId);
        }

        // Calculate best_before
        $bestBefore = match (true) {
            $request->bestBefore !== null => $this->householdCalendar->parseDate($request->bestBefore),
            $product->getDefaultExpiryDays() !== null => $this->householdCalendar
                ->today()
                ->modify(sprintf('+%d days', (int) $product->getDefaultExpiryDays())),
            default => null
        };

        $entries = [];
        for ($i = 0; $i < $request->quantity; $i++) {
            $entry = new StockEntry();
            $entry->setProduct($product);
            $entry->setLocation($location);
            $entry->setBestBefore($bestBefore);
            $this->entityManager->persist($entry);
            $entries[] = $entry;
        }

        $this->entityManager->flush();

        // Dispatch stock change event
        $this->messageBus->dispatch(new StockChangedMessage($productId));

        return $entries;
    }

    /**
     * Consume stock entries at one location (deletes N entries in FIFO order).
     */
    public function consumeStock(ConsumeStockRequest $request): ConsumeResultResponse
    {
        $productId = Uuid::fromString($request->productId);
        $locationId = Uuid::fromString($request->locationId);

        $product = $this->productRepository->find($productId);
        if ($product === null) {
            throw new InvalidProductReferenceException($productId);
        }

        $location = $this->locationRepository->find($locationId);
        if ($location === null) {
            throw new InvalidLocationReferenceException($locationId);
        }

        $deletedIds = $this->entityManager->wrapInTransaction(fn(): array => $this->consumeFifo(
            $productId,
            $locationId,
            $request->quantity
        ));

        $remaining = $this->stockEntryRepository->countByProduct($productId, $locationId);

        $this->messageBus->dispatch(new StockChangedMessage($productId));

        return new ConsumeResultResponse(
            consumed: count($deletedIds),
            deletedEntries: $deletedIds,
            remainingAtLocation: $remaining
        );
    }

    /**
     * Consume several products, each across all locations in FIFO order, all in
     * one transaction: either every product is consumed or none is. Then the
     * shopping list is reconciled once per product, AFTER the commit, so the
     * handler reads durable stock counts rather than an in-flight transaction.
     *
     * @param array<string, int> $quantitiesByProduct units to consume, keyed by RFC 4122 product id
     */
    public function consumeAcrossLocations(array $quantitiesByProduct): void
    {
        $this->entityManager->wrapInTransaction(function () use ($quantitiesByProduct): void {
            foreach ($quantitiesByProduct as $productId => $quantity) {
                $this->consumeFifo(Uuid::fromString($productId), null, $quantity);
            }
        });

        foreach (array_keys($quantitiesByProduct) as $productId) {
            $this->messageBus->dispatch(new StockChangedMessage(Uuid::fromString($productId)));
        }
    }

    /**
     * The one FIFO consume: at a location when given, otherwise across all of them.
     * Must run inside a transaction; it dispatches nothing (its callers do, after commit).
     *
     * Count, select FOR UPDATE and delete happen in the caller's transaction: two
     * concurrent consumers of the last unit cannot both succeed. If the locked
     * select returns fewer rows than counted (a racer got there first), the
     * requester is told the stock was insufficient instead of over-consuming.
     *
     * @return list<Uuid> ids of the deleted entries
     */
    private function consumeFifo(Uuid $productId, ?Uuid $locationId, int $quantity): array
    {
        $available = $this->stockEntryRepository->countByProduct($productId, $locationId);
        if ($available < $quantity) {
            throw self::insufficient($quantity, $available, $locationId);
        }

        $entries = $this->stockEntryRepository->findForFifoConsumption($productId, $locationId, $quantity);
        if (count($entries) < $quantity) {
            throw self::insufficient($quantity, count($entries), $locationId);
        }

        $deletedIds = [];
        foreach ($entries as $entry) {
            $deletedIds[] = $entry->getId();
            $this->entityManager->remove($entry);
        }

        $this->entityManager->flush();

        return $deletedIds;
    }

    private static function insufficient(int $requested, int $available, ?Uuid $locationId): InsufficientStockException
    {
        return $locationId !== null
            ? InsufficientStockException::atLocation($requested, $available)
            : InsufficientStockException::acrossLocations($requested, $available);
    }

    /**
     * Update a stock entry (location and/or best_before).
     */
    public function updateEntry(Uuid $entryId, UpdateStockEntryRequest $request): StockEntry
    {
        $entry = $this->stockEntryRepository->find($entryId);
        if ($entry === null) {
            throw new StockEntryNotFoundException($entryId);
        }

        if ($request->locationId !== null) {
            $locationId = Uuid::fromString($request->locationId);
            $location = $this->locationRepository->find($locationId);
            if ($location === null) {
                throw new InvalidLocationReferenceException($locationId);
            }

            $entry->setLocation($location);
        }

        if ($request->bestBefore !== null) {
            $entry->setBestBefore($this->householdCalendar->parseDate($request->bestBefore));
        }

        $this->entityManager->flush();

        return $entry;
    }

    /**
     * Delete a stock entry.
     */
    public function deleteEntry(Uuid $entryId): void
    {
        $entry = $this->stockEntryRepository->find($entryId);
        if ($entry === null) {
            throw new StockEntryNotFoundException($entryId);
        }

        $productId = $entry->getProduct()->getId();
        $this->entityManager->remove($entry);
        $this->entityManager->flush();

        // Dispatch stock change event
        $this->messageBus->dispatch(new StockChangedMessage($productId));
    }

    /**
     * Stock level of every active product (including those with no stock), by name,
     * optionally only the low ones. Two queries regardless of product count: the
     * levels, and one grouped location breakdown for all of them.
     *
     * @return list<ProductSummaryResponse>
     */
    public function getStockSummary(StockSummaryQuery $query): array
    {
        $levels = $this->productRepository->findActiveStockLevels();
        if ($query->lowStock) {
            $levels = array_values(array_filter($levels, static fn(StockLevel $level): bool => $level->isLow()));
        }

        $locationsByProduct = [];
        foreach ($this->stockEntryRepository->getLocationBreakdownForAll() as $loc) {
            $locationsByProduct[$loc['product_id']][] = new LocationQuantityResponse(
                id: Uuid::fromString($loc['location_id']),
                name: $loc['location_name'],
                quantity: (int) $loc['quantity']
            );
        }

        return array_map(
            static fn(StockLevel $level): ProductSummaryResponse => new ProductSummaryResponse(
                product: ProductBriefResponse::fromEntity($level->product),
                totalQuantity: $level->onHand,
                minStock: $level->product->getMinStock(),
                deficit: $level->deficit(),
                earliestExpiry: $level->earliestExpiry?->format('Y-m-d'),
                locations: $locationsByProduct[$level->product->getId()->toRfc4122()] ?? []
            ),
            $levels
        );
    }

    /**
     * Get all entries, optionally filtered.
     *
     * @return StockEntryResponse[]
     */
    public function getEntries(?Uuid $locationId = null, ?Uuid $productId = null): array
    {
        $entries = match (true) {
            $locationId !== null => $this->stockEntryRepository->findByLocation($locationId),
            $productId !== null => $this->stockEntryRepository->findByProduct($productId),
            default => $this->stockEntryRepository->findAllWithRelations()
        };

        return array_map(fn(StockEntry $entry): StockEntryResponse => StockEntryResponse::fromEntity(
            $entry,
            $this->daysUntilExpiry($entry)
        ), $entries);
    }

    /**
     * Get a single entry.
     */
    public function getEntry(Uuid $entryId): StockEntryResponse
    {
        $entry = $this->stockEntryRepository->find($entryId);
        if ($entry === null) {
            throw new StockEntryNotFoundException($entryId);
        }

        return StockEntryResponse::fromEntity($entry, $this->daysUntilExpiry($entry));
    }

    /**
     * Get expiring entries (includes already expired, ordered by urgency).
     *
     * @return ExpiringEntryResponse[]
     */
    public function getExpiringEntries(int $days): array
    {
        $entries = $this->stockEntryRepository->findExpiring($this->householdCalendar->expiryCutoff($days));

        return array_map(
            function (StockEntry $entry): ExpiringEntryResponse {
                /** @var \DateTimeImmutable $bestBefore - guaranteed non-null by findExpiring query */
                $bestBefore = $entry->getBestBefore();

                return ExpiringEntryResponse::fromEntity($entry, $this->householdCalendar->daysUntil($bestBefore));
            },
            $entries
        );
    }

    private function daysUntilExpiry(StockEntry $entry): ?int
    {
        $bestBefore = $entry->getBestBefore();

        return $bestBefore !== null ? $this->householdCalendar->daysUntil($bestBefore) : null;
    }
}
