<?php

declare(strict_types = 1);

namespace App\Service;

use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Exception\Reference\InvalidProductReferenceException;
use App\Exception\Recipe\RecipeNotCookableException;
use App\Exception\Recipe\RecipeNotFoundException;
use App\Repository\ProductRepository;
use App\Repository\RecipeRepository;
use App\Repository\StockEntryRepository;
use App\Request\SaveRecipeRequest;
use App\Response\Recipe\AddMissingResultResponse;
use App\Response\Recipe\RecipeIngredientResponse;
use App\Response\Recipe\RecipeResponse;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

readonly class RecipeService
{
    // @mago-ignore lint:excessive-parameter-list
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RecipeRepository $recipeRepository,
        private ProductRepository $productRepository,
        private StockEntryRepository $stockEntryRepository,
        private StockEntryService $stockEntryService,
        private ShoppingListService $shoppingListService
    ) {
    }

    /** @return RecipeResponse[] */
    public function list(): array
    {
        $recipes = $this->recipeRepository->findAllOrdered();
        $stockByProduct = $this->stockForRecipes($recipes);

        return array_map(fn(Recipe $recipe): RecipeResponse => $this->toResponse($recipe, $stockByProduct), $recipes);
    }

    public function getResponse(Uuid $id): RecipeResponse
    {
        return $this->respond($this->getRecipe($id));
    }

    public function create(SaveRecipeRequest $request): RecipeResponse
    {
        $recipe = new Recipe();
        $this->applyRequest($recipe, $request);
        $this->entityManager->persist($recipe);
        $this->entityManager->flush();

        return $this->respond($recipe);
    }

    public function update(Uuid $id, SaveRecipeRequest $request): RecipeResponse
    {
        $recipe = $this->getRecipe($id);

        $this->entityManager->wrapInTransaction(function () use ($recipe, $request): void {
            $recipe->clearIngredients();
            $this->entityManager->flush(); // process orphan removals before re-inserting
            $this->applyRequest($recipe, $request);
            $this->entityManager->flush();
        });

        return $this->respond($recipe);
    }

    public function delete(Uuid $id): void
    {
        $recipe = $this->getRecipe($id);
        $this->entityManager->remove($recipe);
        $this->entityManager->flush();
    }

    public function cook(Uuid $id): RecipeResponse
    {
        $recipe = $this->getRecipe($id);
        $stock = $this->stockForRecipes([$recipe]);

        // This check reads outside the consume transaction, and that is fine: for
        // every consumed ingredient the locked consume recounts and throws
        // INSUFFICIENT_STOCK if a concurrent request took the units meanwhile.
        // Ingredients that are not consumed are only checked here; losing one to a
        // race does not corrupt stock, so it does not need a lock.
        $missing = [];
        $toConsume = [];
        foreach ($recipe->getIngredients() as $ingredient) {
            if (self::shortfall($ingredient, $stock) > 0) {
                $missing[] = $ingredient->getProduct()->getName();
            }

            if ($ingredient->isConsumeOnCook()) {
                $toConsume[$ingredient->getProduct()->getId()->toRfc4122()] = $ingredient->getRequiredCount();
            }
        }

        if ($missing !== []) {
            throw new RecipeNotCookableException($id, $missing);
        }

        $this->stockEntryService->consumeAcrossLocations($toConsume);

        return $this->respond($recipe);
    }

    public function addMissingToShoppingList(Uuid $id): AddMissingResultResponse
    {
        $recipe = $this->getRecipe($id);
        $stock = $this->stockForRecipes([$recipe]);
        $added = 0;

        foreach ($recipe->getIngredients() as $ingredient) {
            $shortfall = self::shortfall($ingredient, $stock);
            if (
                $shortfall > 0
                && $this->shoppingListService->addRecipeShortfall($ingredient->getProduct(), $shortfall)
            ) {
                $added++;
            }
        }

        return new AddMissingResultResponse(added: $added);
    }

    private function getRecipe(Uuid $id): Recipe
    {
        $recipe = $this->recipeRepository->find($id);
        if ($recipe === null) {
            throw new RecipeNotFoundException($id);
        }

        return $recipe;
    }

    private function applyRequest(Recipe $recipe, SaveRecipeRequest $request): void
    {
        $recipe->setName($request->name);
        $recipe->setInstructions($request->instructions);
        $recipe->setSourceUrl($request->source_url);

        foreach ($request->ingredients as $payload) {
            $productId = Uuid::fromString($payload->product_id);
            $product = $this->productRepository->find($productId);
            if ($product === null) {
                throw new InvalidProductReferenceException($productId);
            }

            $ingredient = new RecipeIngredient();
            $ingredient->setProduct($product);
            $ingredient->setRequiredCount($payload->required_count);
            $ingredient->setConsumeOnCook($payload->consume_on_cook);
            $recipe->addIngredient($ingredient);
        }
    }

    private function respond(Recipe $recipe): RecipeResponse
    {
        return $this->toResponse($recipe, $this->stockForRecipes([$recipe]));
    }

    /**
     * One grouped stock count for every product used by the given recipes.
     *
     * @param Recipe[] $recipes
     *
     * @return array<string, int> keyed by RFC 4122 product id
     */
    private function stockForRecipes(array $recipes): array
    {
        $productIds = array_merge(...array_map(static fn(Recipe $recipe): array => array_map(
            static fn(RecipeIngredient $ingredient): Uuid => $ingredient->getProduct()->getId(),
            $recipe->getIngredients()->toArray()
        ), $recipes));

        return $this->stockEntryRepository->countByProducts($productIds);
    }

    /**
     * Units of the ingredient's product the household lacks for this recipe; 0 means
     * it has enough. The one "has enough" rule behind cook, add-missing and the response.
     *
     * @param array<string, int> $stockByProduct from stockForRecipes()
     */
    private static function shortfall(RecipeIngredient $ingredient, array $stockByProduct): int
    {
        return max(
            0,
            $ingredient->getRequiredCount() - $stockByProduct[$ingredient->getProduct()->getId()->toRfc4122()]
        );
    }

    /** @param array<string, int> $stockByProduct entry counts keyed by RFC 4122 product id, every ingredient present */
    private function toResponse(Recipe $recipe, array $stockByProduct): RecipeResponse
    {
        $ingredients = [];
        $cookable = true;

        foreach ($recipe->getIngredients() as $ingredient) {
            $product = $ingredient->getProduct();
            $inStock = $stockByProduct[$product->getId()->toRfc4122()];
            $shortfall = self::shortfall($ingredient, $stockByProduct);
            $hasEnough = $shortfall === 0;
            if (!$hasEnough) {
                $cookable = false;
            }

            $ingredients[] = new RecipeIngredientResponse(
                id: $ingredient->getId(),
                product_id: $product->getId(),
                product_name: $product->getName(),
                required_count: $ingredient->getRequiredCount(),
                consume_on_cook: $ingredient->isConsumeOnCook(),
                in_stock: $inStock,
                has_enough: $hasEnough,
                shortfall: $shortfall,
                product_inactive: !$product->isActive()
            );
        }

        return new RecipeResponse(
            id: $recipe->getId(),
            name: $recipe->getName(),
            instructions: $recipe->getInstructions(),
            source_url: $recipe->getSourceUrl(),
            cookable: $ingredients === [] ? false : $cookable,
            ingredients: $ingredients,
            created_at: $recipe->getCreatedAt()
        );
    }
}
