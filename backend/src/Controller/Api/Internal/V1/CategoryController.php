<?php

declare(strict_types = 1);

namespace App\Controller\Api\Internal\V1;

use App\OpenApi\DataResponse;
use App\OpenApi\ListResponse;
use App\OpenApi\ProblemResponse;
use App\Request\SaveCategoryRequest;
use App\Response\Category\CategoryListItemResponse;
use App\Service\CategoryService;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Categories')]
final class CategoryController extends AbstractController
{
    public function __construct(
        private readonly CategoryService $categoryService
    ) {
    }

    #[Route('/categories', name: 'api_categories_list', methods: ['GET'])]
    #[OA\Get(description: 'Returns all product categories with usage counts.', summary: 'List categories')]
    #[ListResponse(CategoryListItemResponse::class, 'List of categories')]
    public function list(): JsonResponse
    {
        $data = $this->categoryService->listItems();

        return $this->json(ListResponse::body($data));
    }

    #[Route('/categories', name: 'api_categories_create', methods: ['POST'])]
    #[OA\Post(summary: 'Create category', description: 'Creates a product category.')]
    #[OA\RequestBody(required: true, content: new Model(type: SaveCategoryRequest::class))]
    #[DataResponse(CategoryListItemResponse::class, 'Category created', Response::HTTP_CREATED)]
    #[ProblemResponse(Response::HTTP_CONFLICT, 'Name already exists (CATEGORY_NAME_TAKEN)')]
    public function create(#[MapRequestPayload] SaveCategoryRequest $request): JsonResponse
    {
        $category = $this->categoryService->create($request);

        return $this->json(DataResponse::body($this->categoryService->toListItem($category)), Response::HTTP_CREATED);
    }

    #[Route(
        '/categories/{uuid}',
        name: 'api_categories_update',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['PATCH']
    )]
    #[OA\Patch(summary: 'Rename category', description: 'Renames a product category.')]
    #[OA\RequestBody(required: true, content: new Model(type: SaveCategoryRequest::class))]
    #[DataResponse(CategoryListItemResponse::class, 'Category updated')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Category not found (CATEGORY_NOT_FOUND)')]
    #[ProblemResponse(Response::HTTP_CONFLICT, 'Name already exists (CATEGORY_NAME_TAKEN)')]
    public function update(Uuid $uuid, #[MapRequestPayload] SaveCategoryRequest $request): JsonResponse
    {
        $category = $this->categoryService->update($uuid, $request);

        return $this->json(DataResponse::body($this->categoryService->toListItem($category)));
    }

    #[Route(
        '/categories/{uuid}',
        name: 'api_categories_delete',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['DELETE']
    )]
    #[OA\Delete(summary: 'Delete category', description: 'Deletes a category only when no products reference it.')]
    #[OA\Response(response: 204, description: 'Category deleted')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Category not found (CATEGORY_NOT_FOUND)')]
    #[ProblemResponse(Response::HTTP_CONFLICT, 'Category is in use (CATEGORY_IN_USE)')]
    public function delete(Uuid $uuid): JsonResponse
    {
        $this->categoryService->delete($uuid);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }
}
