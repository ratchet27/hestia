import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type {
  CreateProductRequest,
  UpdateProductRequest,
} from "../generated/models";
import {
  getApiProductsList,
  postApiProductsCreate,
  putApiProductsUpdate,
} from "../generated/products/products";
import { invalidateAfter } from "./invalidation";
import { type ProductFilters, queryKeys } from "./keys";
import { unwrap } from "./unwrap";

export function useProducts(filters: ProductFilters = {}) {
  const { includeArchived = false } = filters;

  return useQuery({
    queryKey: queryKeys.products.list({ includeArchived }),
    queryFn: async () =>
      unwrap(
        await getApiProductsList(
          includeArchived ? { include_archived: true } : undefined,
        ),
      ),
  });
}

export function useCreateProduct() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (data: CreateProductRequest) =>
      unwrap(await postApiProductsCreate(data)),
    onSuccess: () => {
      invalidateAfter(queryClient, "products");
    },
  });
}

export function useUpdateProduct() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      id,
      data,
    }: {
      id: string;
      data: UpdateProductRequest;
    }) => unwrap(await putApiProductsUpdate(id, data)),
    onSuccess: () => {
      invalidateAfter(queryClient, "products");
    },
  });
}
