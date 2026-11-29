import {
  type QueryMeta,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";
import type {
  AddShoppingItemRequest,
  ShoppingItemResponse,
  UpdateShoppingItemRequest,
} from "../generated/models";
import {
  deleteApiShoppingListDelete,
  getApiShoppingListList,
  patchApiShoppingListUpdate,
  postApiShoppingListCreate,
} from "../generated/shopping-list/shopping-list";
import { invalidateAfter } from "./invalidation";
import { queryKeys } from "./keys";
import { unwrap } from "./unwrap";

/** Pass `{ handlesError: true }` when the caller renders this query's error itself. */
export function useShoppingList(meta?: QueryMeta) {
  return useQuery({
    meta,
    queryKey: queryKeys.shoppingList.list(),
    queryFn: async () => {
      return unwrap(await getApiShoppingListList());
    },
  });
}

export function useAddShoppingItem() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (data: AddShoppingItemRequest) => {
      return unwrap(await postApiShoppingListCreate(data));
    },
    onSuccess: () => {
      invalidateAfter(queryClient, "shoppingList");
    },
  });
}

export function useUpdateShoppingItem() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      id,
      data,
    }: {
      id: string;
      data: UpdateShoppingItemRequest;
    }) => {
      return unwrap(await patchApiShoppingListUpdate(id, data));
    },
    onSuccess: () => {
      invalidateAfter(queryClient, "shoppingList");
    },
  });
}

export function useDeleteShoppingItem() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: string) => deleteApiShoppingListDelete(id),
    onMutate: async (id: string) => {
      await queryClient.cancelQueries({
        queryKey: queryKeys.shoppingList.list(),
      });
      const previous = queryClient.getQueryData<ShoppingItemResponse[]>(
        queryKeys.shoppingList.list(),
      );
      queryClient.setQueryData<ShoppingItemResponse[]>(
        queryKeys.shoppingList.list(),
        (old) => old?.filter((item) => item.id !== id) ?? [],
      );
      return { previous };
    },
    onError: (_err, _id, context) => {
      if (context?.previous) {
        queryClient.setQueryData(
          queryKeys.shoppingList.list(),
          context.previous,
        );
      }
    },
    onSettled: () => {
      invalidateAfter(queryClient, "shoppingList");
    },
  });
}
