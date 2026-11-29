<?php

declare(strict_types = 1);

namespace App\Controller\Api\Internal\V1;

use App\OpenApi\DataResponse;
use App\OpenApi\ListResponse;
use App\OpenApi\ProblemResponse;
use App\Request\AddShoppingItemRequest;
use App\Request\UpdateShoppingItemRequest;
use App\Response\ShoppingList\ClearCompletedResultResponse;
use App\Response\ShoppingList\ShoppingItemResponse;
use App\Service\ShoppingListService;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Shopping List')]
final class ShoppingListController extends AbstractController
{
    public function __construct(
        private readonly ShoppingListService $shoppingListService
    ) {
    }

    #[Route('/shopping-list', name: 'api_shopping_list_list', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get shopping list',
        description: 'Returns all shopping list items, ordered by done status then creation date.'
    )]
    #[ListResponse(ShoppingItemResponse::class, 'Shopping list items')]
    public function list(): JsonResponse
    {
        $items = $this->shoppingListService->getAll();
        $data = array_map(ShoppingItemResponse::fromEntity(...), $items);

        return $this->json(ListResponse::body($data));
    }

    #[Route('/shopping-list', name: 'api_shopping_list_create', methods: ['POST'])]
    #[OA\Post(
        summary: 'Add item to shopping list',
        description: 'Adds an item to the shopping list. If product already exists, merges with existing item (max amount, converts to manual).'
    )]
    #[OA\RequestBody(required: true, content: new Model(type: AddShoppingItemRequest::class))]
    #[DataResponse(ShoppingItemResponse::class, 'Item created', Response::HTTP_CREATED)]
    #[ProblemResponse(
        Response::HTTP_UNPROCESSABLE_ENTITY,
        'Validation failed (VALIDATION_ERROR), or the product does not exist (INVALID_PRODUCT_REFERENCE)'
    )]
    public function create(#[MapRequestPayload] AddShoppingItemRequest $request): JsonResponse
    {
        $item = $this->shoppingListService->addItem($request);

        return $this->json(DataResponse::body(ShoppingItemResponse::fromEntity($item)), Response::HTTP_CREATED);
    }

    #[Route(
        '/shopping-list/{uuid}',
        name: 'api_shopping_list_show',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['GET']
    )]
    #[OA\Get(summary: 'Get shopping list item', description: 'Returns a single shopping list item.')]
    #[DataResponse(ShoppingItemResponse::class, 'Shopping list item')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Item not found (SHOPPING_LIST_ITEM_NOT_FOUND)')]
    public function show(Uuid $uuid): JsonResponse
    {
        $item = $this->shoppingListService->getItem($uuid);

        return $this->json(DataResponse::body(ShoppingItemResponse::fromEntity($item)));
    }

    #[Route(
        '/shopping-list/{uuid}',
        name: 'api_shopping_list_update',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['PATCH']
    )]
    #[OA\Patch(summary: 'Update shopping list item', description: 'Updates an item amount, note, or done status.')]
    #[OA\RequestBody(required: true, content: new Model(type: UpdateShoppingItemRequest::class))]
    #[DataResponse(ShoppingItemResponse::class, 'Updated item')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Item not found (SHOPPING_LIST_ITEM_NOT_FOUND)')]
    public function update(Uuid $uuid, #[MapRequestPayload] UpdateShoppingItemRequest $request): JsonResponse
    {
        $item = $this->shoppingListService->updateItem($uuid, $request);

        return $this->json(DataResponse::body(ShoppingItemResponse::fromEntity($item)));
    }

    #[Route(
        '/shopping-list/{uuid}',
        name: 'api_shopping_list_delete',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['DELETE']
    )]
    #[OA\Delete(summary: 'Delete shopping list item', description: 'Removes an item from the shopping list.')]
    #[OA\Response(response: 204, description: 'Item deleted')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Item not found (SHOPPING_LIST_ITEM_NOT_FOUND)')]
    public function delete(Uuid $uuid): JsonResponse
    {
        $this->shoppingListService->deleteItem($uuid);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/shopping-list/clear-completed', name: 'api_shopping_list_clear_completed', methods: ['POST'])]
    #[OA\Post(
        summary: 'Clear completed items',
        description: 'Removes all items marked as done from the shopping list.'
    )]
    #[DataResponse(ClearCompletedResultResponse::class, 'Items cleared')]
    public function clearCompleted(): JsonResponse
    {
        return $this->json(DataResponse::body($this->shoppingListService->clearCompleted()));
    }
}
