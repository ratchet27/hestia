<?php

declare(strict_types = 1);

namespace App\Controller\Api\Internal\V1;

use App\OpenApi\DataResponse;
use App\OpenApi\ListResponse;
use App\OpenApi\ProblemResponse;
use App\Request\SaveLocationRequest;
use App\Response\Location\LocationListItemResponse;
use App\Service\LocationService;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Locations')]
final class LocationController extends AbstractController
{
    public function __construct(
        private readonly LocationService $locationService
    ) {
    }

    #[Route('/locations', name: 'api_locations_list', methods: ['GET'])]
    #[OA\Get(description: 'Returns all storage locations with usage counts.', summary: 'List locations')]
    #[ListResponse(LocationListItemResponse::class, 'List of locations')]
    public function list(): JsonResponse
    {
        $data = $this->locationService->listItems();

        return $this->json(ListResponse::body($data));
    }

    #[Route('/locations', name: 'api_locations_create', methods: ['POST'])]
    #[OA\Post(summary: 'Create location', description: 'Creates a storage location.')]
    #[OA\RequestBody(required: true, content: new Model(type: SaveLocationRequest::class))]
    #[DataResponse(LocationListItemResponse::class, 'Location created', Response::HTTP_CREATED)]
    #[ProblemResponse(Response::HTTP_CONFLICT, 'Name already exists (LOCATION_NAME_TAKEN)')]
    public function create(#[MapRequestPayload] SaveLocationRequest $request): JsonResponse
    {
        $location = $this->locationService->create($request);

        return $this->json(DataResponse::body($this->locationService->toListItem($location)), Response::HTTP_CREATED);
    }

    #[Route(
        '/locations/{uuid}',
        name: 'api_locations_update',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['PATCH']
    )]
    #[OA\Patch(summary: 'Rename location', description: 'Renames a storage location.')]
    #[OA\RequestBody(required: true, content: new Model(type: SaveLocationRequest::class))]
    #[DataResponse(LocationListItemResponse::class, 'Location updated')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Location not found (LOCATION_NOT_FOUND)')]
    #[ProblemResponse(Response::HTTP_CONFLICT, 'Name already exists (LOCATION_NAME_TAKEN)')]
    public function update(Uuid $uuid, #[MapRequestPayload] SaveLocationRequest $request): JsonResponse
    {
        $location = $this->locationService->update($uuid, $request);

        return $this->json(DataResponse::body($this->locationService->toListItem($location)));
    }

    #[Route(
        '/locations/{uuid}',
        name: 'api_locations_delete',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['DELETE']
    )]
    #[OA\Delete(summary: 'Delete location', description: 'Deletes a location only when nothing references it.')]
    #[OA\Response(response: 204, description: 'Location deleted')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Location not found (LOCATION_NOT_FOUND)')]
    #[ProblemResponse(Response::HTTP_CONFLICT, 'Location is in use (LOCATION_IN_USE)')]
    public function delete(Uuid $uuid): JsonResponse
    {
        $this->locationService->delete($uuid);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }
}
