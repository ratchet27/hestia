<?php

declare(strict_types = 1);

namespace App\Service;

use App\Entity\Location;
use App\Exception\Location\LocationInUseException;
use App\Exception\Location\LocationNameTakenException;
use App\Exception\Location\LocationNotFoundException;
use App\Repository\LocationRepository;
use App\Repository\ProductRepository;
use App\Repository\StockEntryRepository;
use App\Request\SaveLocationRequest;
use App\Response\Location\LocationListItemResponse;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Category and Location are deliberately parallel (entity, repository, service, controller, requests,
 * responses, exceptions): a change to one is expected in the other. The only intended difference is
 * what counts as usage (here: products defaulting to it plus stock entries there).
 */
readonly class LocationService
{
    public function __construct(
        private EntityManagerInterface $em,
        private LocationRepository $locationRepository,
        private ProductRepository $productRepository,
        private StockEntryRepository $stockEntryRepository
    ) {
    }

    /**
     * List items with usage counts: three queries total, not two COUNTs per row.
     *
     * @return LocationListItemResponse[]
     */
    public function list(): array
    {
        $products = $this->productRepository->countByDefaultLocationGrouped();
        $stock = $this->stockEntryRepository->countByLocationGrouped();

        return array_map(static function (Location $location) use ($products, $stock): LocationListItemResponse {
            $key = $location->getId()->toRfc4122();

            return new LocationListItemResponse(
                $location->getId(),
                $location->getName(),
                ( $products[$key] ?? 0 ) + ( $stock[$key] ?? 0 )
            );
        }, $this->locationRepository->findAllOrderedByName());
    }

    public function create(SaveLocationRequest $request): LocationListItemResponse
    {
        $location = new Location();
        $location->setName($request->name);

        $this->em->persist($location);
        UniqueConstraint::flushOr(
            $this->em,
            static fn(): LocationNameTakenException => new LocationNameTakenException($request->name)
        );

        return $this->toListItem($location);
    }

    public function update(Uuid $id, SaveLocationRequest $request): LocationListItemResponse
    {
        $location = $this->getLocation($id);

        if ($request->name !== $location->getName()) {
            $location->setName($request->name);
            UniqueConstraint::flushOr(
                $this->em,
                static fn(): LocationNameTakenException => new LocationNameTakenException($request->name)
            );
        }

        return $this->toListItem($location);
    }

    public function delete(Uuid $id): void
    {
        $location = $this->getLocation($id);

        $usage = $this->usageCount($location);
        if ($usage > 0) {
            throw new LocationInUseException($usage);
        }

        $this->em->remove($location);
        $this->em->flush();
    }

    private function toListItem(Location $location): LocationListItemResponse
    {
        return new LocationListItemResponse($location->getId(), $location->getName(), $this->usageCount($location));
    }

    private function usageCount(Location $location): int
    {
        return (
            $this->productRepository->count(['defaultLocation' => $location])
            + $this->stockEntryRepository->count(['location' => $location])
        );
    }

    private function getLocation(Uuid $id): Location
    {
        return $this->locationRepository->find($id) ?? throw new LocationNotFoundException($id);
    }
}
