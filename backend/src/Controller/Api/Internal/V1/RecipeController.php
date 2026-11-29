<?php

declare(strict_types = 1);

namespace App\Controller\Api\Internal\V1;

use App\OpenApi\DataResponse;
use App\OpenApi\ListResponse;
use App\OpenApi\ProblemResponse;
use App\Request\SaveRecipeRequest;
use App\Response\Recipe\AddMissingResultResponse;
use App\Response\Recipe\RecipeResponse;
use App\Service\RecipeService;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Recipes')]
final class RecipeController extends AbstractController
{
    public function __construct(
        private readonly RecipeService $recipeService
    ) {
    }

    #[Route('/recipes', name: 'api_recipes_list', methods: ['GET'])]
    #[OA\Get(description: 'Returns all recipes ordered by name.', summary: 'List recipes')]
    #[ListResponse(RecipeResponse::class, 'List of recipes')]
    public function list(): JsonResponse
    {
        $items = $this->recipeService->list();

        return $this->json(ListResponse::body($items));
    }

    #[Route(
        '/recipes/{uuid}',
        name: 'api_recipes_show',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['GET']
    )]
    #[OA\Get(description: 'Returns a single recipe by its UUID.', summary: 'Get recipe')]
    #[DataResponse(RecipeResponse::class, 'Recipe details')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Recipe not found (RECIPE_NOT_FOUND)')]
    public function show(Uuid $uuid): JsonResponse
    {
        return $this->json(DataResponse::body($this->recipeService->getResponse($uuid)));
    }

    #[Route('/recipes', name: 'api_recipes_create', methods: ['POST'])]
    #[OA\Post(description: 'Creates a new recipe.', summary: 'Create recipe')]
    #[OA\RequestBody(required: true, content: new Model(type: SaveRecipeRequest::class))]
    #[DataResponse(RecipeResponse::class, 'Recipe created', Response::HTTP_CREATED)]
    #[ProblemResponse(
        Response::HTTP_UNPROCESSABLE_ENTITY,
        'Validation failed (VALIDATION_ERROR), or an ingredient product does not exist (INVALID_PRODUCT_REFERENCE)'
    )]
    public function create(#[MapRequestPayload] SaveRecipeRequest $request): JsonResponse
    {
        return $this->json(DataResponse::body($this->recipeService->create($request)), Response::HTTP_CREATED);
    }

    #[Route(
        '/recipes/{uuid}',
        name: 'api_recipes_update',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['PUT']
    )]
    #[OA\Put(description: 'Updates an existing recipe.', summary: 'Update recipe')]
    #[OA\RequestBody(required: true, content: new Model(type: SaveRecipeRequest::class))]
    #[DataResponse(RecipeResponse::class, 'Recipe updated')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Recipe not found (RECIPE_NOT_FOUND)')]
    #[ProblemResponse(
        Response::HTTP_UNPROCESSABLE_ENTITY,
        'Validation failed (VALIDATION_ERROR), or an ingredient product does not exist (INVALID_PRODUCT_REFERENCE)'
    )]
    public function update(Uuid $uuid, #[MapRequestPayload] SaveRecipeRequest $request): JsonResponse
    {
        return $this->json(DataResponse::body($this->recipeService->update($uuid, $request)));
    }

    #[Route(
        '/recipes/{uuid}',
        name: 'api_recipes_delete',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['DELETE']
    )]
    #[OA\Delete(description: 'Deletes a recipe.', summary: 'Delete recipe')]
    #[OA\Response(response: 204, description: 'Recipe deleted')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Recipe not found (RECIPE_NOT_FOUND)')]
    public function delete(Uuid $uuid): JsonResponse
    {
        $this->recipeService->delete($uuid);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(
        '/recipes/{uuid}/cook',
        name: 'api_recipes_cook',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['POST']
    )]
    #[OA\Post(description: 'Cooks the recipe, consuming ingredients marked consume_on_cook.', summary: 'Cook recipe')]
    #[DataResponse(RecipeResponse::class, 'Recipe cooked')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Recipe not found (RECIPE_NOT_FOUND)')]
    #[ProblemResponse(Response::HTTP_CONFLICT, 'Not all ingredients are in stock (RECIPE_NOT_COOKABLE)')]
    public function cook(Uuid $uuid): JsonResponse
    {
        return $this->json(DataResponse::body($this->recipeService->cook($uuid)));
    }

    #[Route(
        '/recipes/{uuid}/add-missing-to-shopping-list',
        name: 'api_recipes_add_missing_to_shopping_list',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['POST']
    )]
    #[OA\Post(
        description: 'Adds missing ingredients (shortfall) to the shopping list with RECIPE source.',
        summary: 'Add missing ingredients to shopping list'
    )]
    #[DataResponse(AddMissingResultResponse::class, 'Missing ingredients added')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Recipe not found (RECIPE_NOT_FOUND)')]
    public function addMissing(Uuid $uuid): JsonResponse
    {
        return $this->json(DataResponse::body($this->recipeService->addMissingToShoppingList($uuid)));
    }
}
