import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { AddStockRequest, ConsumeStockRequest } from "../generated/models";
import {
  getApiStocksEntriesList,
  getApiStocksExpiring,
  postApiStocksAdd,
  postApiStocksConsume,
} from "../generated/stock/stock";
import { invalidateAfter } from "./invalidation";
import { queryKeys, type StockFilters } from "./keys";
import { unwrap } from "./unwrap";

export function useStockEntries(filters?: StockFilters) {
  return useQuery({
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

export function useExpiringStock(days: number = 7) {
  return useQuery({
    queryKey: queryKeys.stocks.expiring(days),
    queryFn: async () => {
      return unwrap(await getApiStocksExpiring({ days }));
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
