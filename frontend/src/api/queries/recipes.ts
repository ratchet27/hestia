import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { SaveRecipeRequest } from "../generated/models";
import {
  getApiInternalV1RecipesIndex,
  postApiInternalV1RecipesAddMissing,
  postApiInternalV1RecipesCook,
  postApiInternalV1RecipesCreate,
  putApiInternalV1RecipesUpdate,
} from "../generated/recipes/recipes";
import { invalidateAfter } from "./invalidation";
import { queryKeys } from "./keys";
import { unwrap } from "./unwrap";

export function useRecipes() {
  return useQuery({
    queryKey: queryKeys.recipes.list(),
    queryFn: async () => {
      return unwrap(await getApiInternalV1RecipesIndex());
    },
  });
}

export function useCreateRecipe() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (data: SaveRecipeRequest) => {
      return unwrap(await postApiInternalV1RecipesCreate(data));
    },
    onSuccess: () => {
      invalidateAfter(queryClient, "recipes");
    },
  });
}

export function useUpdateRecipe() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      id,
      data,
    }: {
      id: string;
      data: SaveRecipeRequest;
    }) => {
      return unwrap(await putApiInternalV1RecipesUpdate(id, data));
    },
    onSuccess: () => {
      invalidateAfter(queryClient, "recipes");
    },
  });
}

export function useCookRecipe() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: string) => {
      return unwrap(await postApiInternalV1RecipesCook(id));
    },
    onSuccess: () => {
      // Cooking consumes stock (which also reconciles the shopping list).
      invalidateAfter(queryClient, "recipes");
      invalidateAfter(queryClient, "stocks");
    },
  });
}

export function useAddMissingToShoppingList() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: string) => {
      return unwrap(await postApiInternalV1RecipesAddMissing(id));
    },
    onSuccess: () => {
      invalidateAfter(queryClient, "shoppingList");
    },
  });
}
