<?php

declare(strict_types = 1);

namespace App\Controller\Api\Internal\V1;

use App\OpenApi\DataResponse;
use App\OpenApi\ListResponse;
use App\OpenApi\ProblemResponse;
use App\Request\AddStockRequest;
use App\Request\ConsumeStockRequest;
use App\Request\ExpiringStockQuery;
use App\Request\StockEntriesQuery;
use App\Request\UpdateStockEntryRequest;
use App\Response\Stock\AddStockResultResponse;
use App\Response\Stock\ConsumeResultResponse;
use App\Response\Stock\ExpiringEntryResponse;
use App\Response\Stock\ProductSummaryResponse;
use App\Response\Stock\StockEntryResponse;
use App\Service\StockEntryService;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Stock')]
final class StockController extends AbstractController
{
    public function __construct(
        private readonly StockEntryService $stockEntryService
    ) {
    }

    #[Route('/stocks', name: 'api_internal_v1_stocks_summary', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get stock summary',
        description: 'Returns stock summary aggregated by product with location breakdown.'
    )]
    #[OA\Parameter(name: 'low_stock', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'))]
    #[ListResponse(ProductSummaryResponse::class, 'Stock summary')]
    public function summary(Request $request): JsonResponse
    {
        $lowStockOnly = $request->query->getBoolean('low_stock', false);
        $data = $this->stockEntryService->getStockSummary($lowStockOnly);

        return $this->json(ListResponse::body($data));
    }

    #[Route('/stocks/entries', name: 'api_internal_v1_stocks_entries_list', methods: ['GET'])]
    #[OA\Get(summary: 'List stock entries', description: 'Returns individual stock entries with optional filtering.')]
    #[OA\Parameter(
        name: 'location',
        in: 'query',
        required: false,
        schema: new OA\Schema(type: 'string', format: 'uuid')
    )]
    #[OA\Parameter(
        name: 'product',
        in: 'query',
        required: false,
        schema: new OA\Schema(type: 'string', format: 'uuid')
    )]
    #[ListResponse(StockEntryResponse::class, 'List of entries')]
    public function listEntries(
        #[MapQueryString]
        StockEntriesQuery $query = new StockEntriesQuery()
    ): JsonResponse {
        $data = $this->stockEntryService->getEntries(
            locationId: $query->location !== null ? Uuid::fromString($query->location) : null,
            productId: $query->product !== null ? Uuid::fromString($query->product) : null
        );

        return $this->json(ListResponse::body($data));
    }

    #[Route(
        '/stocks/entries/{uuid}',
        name: 'api_internal_v1_stocks_entries_show',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['GET']
    )]
    #[OA\Get(summary: 'Get stock entry', description: 'Returns a single stock entry by ID.')]
    #[DataResponse(StockEntryResponse::class, 'Stock entry')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Entry not found (STOCK_ENTRY_NOT_FOUND)')]
    public function showEntry(Uuid $uuid): JsonResponse
    {
        $entry = $this->stockEntryService->getEntry($uuid);

        return $this->json(DataResponse::body($entry));
    }

    #[Route('/stocks/expiring', name: 'api_internal_v1_stocks_expiring', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get expiring entries',
        description: 'Returns entries expiring within N days, including already expired. Ordered by urgency.'
    )]
    #[ListResponse(ExpiringEntryResponse::class, 'Expiring entries')]
    public function expiring(
        #[MapQueryString]
        ExpiringStockQuery $query = new ExpiringStockQuery()
    ): JsonResponse {
        $data = $this->stockEntryService->getExpiringEntries($query->days);

        return $this->json(ListResponse::body($data));
    }

    #[Route('/stocks/add', name: 'api_internal_v1_stocks_add', methods: ['POST'])]
    #[OA\Post(summary: 'Add stock', description: 'Creates N stock entries (one per unit).')]
    #[OA\RequestBody(required: true, content: new Model(type: AddStockRequest::class))]
    #[DataResponse(AddStockResultResponse::class, 'Entries created', Response::HTTP_CREATED)]
    #[ProblemResponse(
        Response::HTTP_BAD_REQUEST,
        'Malformed or empty JSON body (BAD_REQUEST), or the product is archived (PRODUCT_NOT_ACTIVE)'
    )]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Product not found (PRODUCT_NOT_FOUND)')]
    #[ProblemResponse(
        Response::HTTP_UNPROCESSABLE_ENTITY,
        'Validation failed (VALIDATION_ERROR), or the location does not exist (INVALID_LOCATION_REFERENCE)'
    )]
    public function add(#[MapRequestPayload] AddStockRequest $request): JsonResponse
    {
        $entries = $this->stockEntryService->addStock($request);

        return $this->json(DataResponse::body(AddStockResultResponse::fromEntities($entries)), Response::HTTP_CREATED);
    }

    #[Route('/stocks/consume', name: 'api_internal_v1_stocks_consume', methods: ['POST'])]
    #[OA\Post(summary: 'Consume stock', description: 'Deletes N entries in FIFO order from specified location.')]
    #[OA\RequestBody(required: true, content: new Model(type: ConsumeStockRequest::class))]
    #[DataResponse(ConsumeResultResponse::class, 'Consumption result')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Product not found (PRODUCT_NOT_FOUND)')]
    #[ProblemResponse(Response::HTTP_CONFLICT, 'Not enough stock at the location (INSUFFICIENT_STOCK)')]
    #[ProblemResponse(
        Response::HTTP_UNPROCESSABLE_ENTITY,
        'Validation failed (VALIDATION_ERROR), or the location does not exist (INVALID_LOCATION_REFERENCE)'
    )]
    public function consume(#[MapRequestPayload] ConsumeStockRequest $request): JsonResponse
    {
        $result = $this->stockEntryService->consumeStock($request);

        return $this->json(DataResponse::body($result));
    }

    #[Route(
        '/stocks/entries/{uuid}',
        name: 'api_internal_v1_stocks_entries_update',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['PATCH']
    )]
    #[OA\Patch(summary: 'Update stock entry', description: 'Updates entry location and/or best_before.')]
    #[OA\RequestBody(required: true, content: new Model(type: UpdateStockEntryRequest::class))]
    #[DataResponse(StockEntryResponse::class, 'Updated entry')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Entry not found (STOCK_ENTRY_NOT_FOUND)')]
    #[ProblemResponse(
        Response::HTTP_UNPROCESSABLE_ENTITY,
        'Validation failed (VALIDATION_ERROR), or the location does not exist (INVALID_LOCATION_REFERENCE)'
    )]
    public function updateEntry(Uuid $uuid, #[MapRequestPayload] UpdateStockEntryRequest $request): JsonResponse
    {
        $entry = $this->stockEntryService->updateEntry($uuid, $request);

        return $this->json(DataResponse::body($this->stockEntryService->getEntry($entry->getId())));
    }

    #[Route(
        '/stocks/entries/{uuid}',
        name: 'api_internal_v1_stocks_entries_delete',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['DELETE']
    )]
    #[OA\Delete(summary: 'Delete stock entry', description: 'Removes a single stock entry.')]
    #[OA\Response(response: 204, description: 'Entry deleted')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Entry not found (STOCK_ENTRY_NOT_FOUND)')]
    public function deleteEntry(Uuid $uuid): JsonResponse
    {
        $this->stockEntryService->deleteEntry($uuid);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }
}
