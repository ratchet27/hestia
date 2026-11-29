import {
  type QueryMeta,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";
import type { AddStockRequest, ConsumeStockRequest } from "../generated/models";
import {
  getApiStocksEntriesList,
  getApiStocksExpiring,
  getApiStocksSummary,
  postApiStocksAdd,
  postApiStocksConsume,
} from "../generated/stock/stock";
import { invalidateAfter } from "./invalidation";
import { queryKeys, type StockFilters } from "./keys";
import { unwrap } from "./unwrap";

/** Pass `{ handlesError: true }` as `meta` when the caller renders this query's error itself. */
export function useStockEntries(filters?: StockFilters, meta?: QueryMeta) {
  return useQuery({
    meta,
    queryKey: queryKeys.stocks.entries(filters),
    queryFn: async () => {
      return unwrap(
        await getApiStocksEntriesList({
          location: filters?.locationId,
          product: filters?.productId,
        }),
      );
    },
  });
}

/**
 * Entries expiring within `days` household days, plus the already expired. Without `days`
 * the backend's default window applies (ExpiringStockQuery::DEFAULT_DAYS, carried by the
 * spec); pass it only for a screen that deliberately wants a different window.
 */
export function useExpiringStock(days?: number, meta?: QueryMeta) {
  return useQuery({
    meta,
    queryKey: queryKeys.stocks.expiring(days),
    queryFn: async () => {
      return unwrap(await getApiStocksExpiring({ days }));
    },
  });
}

/**
 * Active products below their minimum stock, with `total_quantity`, `min_stock`
 * and `deficit` as the backend computes them (backend StockLevel).
 * Products with no stock at all are included.
 */
export function useLowStock(meta?: QueryMeta) {
  return useQuery({
    meta,
    queryKey: queryKeys.stocks.lowStock(),
    queryFn: async () => {
      return unwrap(await getApiStocksSummary({ low_stock: true }));
    },
  });
}

export function useAddStock() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (data: AddStockRequest) => {
      return unwrap(await postApiStocksAdd(data));
    },
    onSuccess: () => {
      invalidateAfter(queryClient, "stocks");
    },
  });
}

export function useConsumeStock() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (data: ConsumeStockRequest) => {
      return unwrap(await postApiStocksConsume(data));
    },
    onSuccess: () => {
      invalidateAfter(queryClient, "stocks");
    },
  });
}
