import {
  type MutationMeta,
  type QueryMeta,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";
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

/** Pass `{ handlesError: true }` when the caller renders this query's error itself. */
export function useProducts(filters: ProductFilters = {}, meta?: QueryMeta) {
  const { includeArchived = false } = filters;

  return useQuery({
    meta,
    queryKey: queryKeys.products.list({ includeArchived }),
    queryFn: async () =>
      unwrap(
        await getApiProductsList(
          includeArchived ? { include_archived: true } : undefined,
        ),
      ),
  });
}

/** Pass `{ handlesError: true }` when the caller reports this mutation's errors itself. */
export function useCreateProduct(meta?: MutationMeta) {
  const queryClient = useQueryClient();

  return useMutation({
    meta,
    mutationFn: async (data: CreateProductRequest) =>
      unwrap(await postApiProductsCreate(data)),
    onSuccess: () => {
      invalidateAfter(queryClient, "products");
    },
  });
}

/** Pass `{ handlesError: true }` when the caller reports this mutation's errors itself. */
export function useUpdateProduct(meta?: MutationMeta) {
  const queryClient = useQueryClient();

  return useMutation({
    meta,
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
