import type { QueryClient } from "@tanstack/react-query";
import { queryKeys } from "./keys";

// Query roots per resource. Every key of a resource extends its `all` root
// (see keys.ts), so invalidating the root covers the whole resource.
const ROOTS = {
  products: queryKeys.products.all,
  categories: queryKeys.categories.all,
  locations: queryKeys.locations.all,
  stocks: queryKeys.stocks.all,
  shoppingList: queryKeys.shoppingList.all,
  recipes: queryKeys.recipes.all,
  tasks: queryKeys.tasks.all,
  chores: queryKeys.chores.all,
} as const;

export type Resource = keyof typeof ROOTS;

// "A write to resource X stales these resource roots." Each row lists X itself
// plus every other resource whose responses embed or count data derived from
// X (verified against backend/src/Response/** and the *Service classes).
// `auth` and `telegram` are intentionally absent: nothing else derives from them.
export const AFFECTS = {
  // - stocks: the entries/expiring lists and the stock levels themselves.
  // - shoppingList: StockChangedHandler reconciles AUTO shopping items.
  // - recipes: RecipeService computes `in_stock`, `has_enough`, `shortfall`
  //   and `cookable` from stock entry counts.
  // - locations: LocationService::usageCount = products + stock entries
  //   (drives the Settings delete guard).
  stocks: ["stocks", "shoppingList", "recipes", "locations"],
  // - products: lists/detail.
  // - shoppingList: min_stock/active changes reconcile AUTO items, and
  //   ShoppingItemResponse.name is the linked product's name.
  // - stocks: StockEntryResponse/ExpiringEntryResponse embed
  //   ProductBriefResponse (name, unit); the stock levels (GET /stocks)
  //   list every active product with its min_stock and deficit.
  // - recipes: ingredients embed product_name and product_inactive.
  // - categories: CategoryService::usageCount = products in the category.
  // - locations: LocationService::usageCount counts products by default location.
  products: [
    "products",
    "shoppingList",
    "stocks",
    "recipes",
    "categories",
    "locations",
  ],
  // - categories: the list itself.
  // - products: ProductResponse embeds category (id, name).
  categories: ["categories", "products"],
  // - locations: the list itself.
  // - products: ProductResponse embeds defaultLocation (id, name).
  // - stocks: StockEntryResponse/ExpiringEntryResponse embed location (id, name).
  locations: ["locations", "products", "stocks"],
  // - recipes: the list itself. Nothing else shows recipe data.
  recipes: ["recipes"],
  // - shoppingList: the list itself. Nothing else derives from shopping items.
  shoppingList: ["shoppingList"],
  tasks: ["tasks"],
  chores: ["chores"],
} as const satisfies Record<Resource, readonly Resource[]>;

/** Invalidate every query root made stale by a write to `resource`. */
export async function invalidateAfter(
  queryClient: QueryClient,
  resource: Resource,
): Promise<void> {
  await Promise.all(
    AFFECTS[resource].map((affected) =>
      queryClient.invalidateQueries({ queryKey: ROOTS[affected] }),
    ),
  );
}
