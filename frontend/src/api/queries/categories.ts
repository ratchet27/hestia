import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  deleteApiCategoriesDelete,
  getApiCategoriesList,
  patchApiCategoriesUpdate,
  postApiCategoriesCreate,
} from "../generated/categories/categories";
import { invalidateAfter } from "./invalidation";
import { queryKeys } from "./keys";
import { unwrap } from "./unwrap";

export function useCategories() {
  return useQuery({
    queryKey: queryKeys.categories.all,
    queryFn: async () => {
      return unwrap(await getApiCategoriesList());
    },
    staleTime: 10 * 60 * 1000,
  });
}

export function useCreateCategory() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (name: string) => postApiCategoriesCreate({ name }),
    onSuccess: () => invalidateAfter(queryClient, "categories"),
  });
}

export function useRenameCategory() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, name }: { id: string; name: string }) =>
      patchApiCategoriesUpdate(id, { name }),
    onSuccess: () => invalidateAfter(queryClient, "categories"),
  });
}

export function useDeleteCategory() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: string) => deleteApiCategoriesDelete(id),
    onSuccess: () => invalidateAfter(queryClient, "categories"),
  });
}
