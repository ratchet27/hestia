import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { SaveRecipeRequest } from "../generated/models";
import {
  getApiRecipesList,
  postApiRecipesAddMissingToShoppingList,
  postApiRecipesCook,
  postApiRecipesCreate,
  putApiRecipesUpdate,
} from "../generated/recipes/recipes";
import { invalidateAfter } from "./invalidation";
import { queryKeys } from "./keys";
import { unwrap } from "./unwrap";

export function useRecipes() {
  return useQuery({
    queryKey: queryKeys.recipes.list(),
    queryFn: async () => {
      return unwrap(await getApiRecipesList());
    },
  });
}

export function useCreateRecipe() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (data: SaveRecipeRequest) => {
      return unwrap(await postApiRecipesCreate(data));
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
      return unwrap(await putApiRecipesUpdate(id, data));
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
      return unwrap(await postApiRecipesCook(id));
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
      return unwrap(await postApiRecipesAddMissingToShoppingList(id));
    },
    onSuccess: () => {
      invalidateAfter(queryClient, "shoppingList");
    },
  });
}
