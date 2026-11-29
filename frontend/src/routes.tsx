import type { ComponentType, ReactElement } from "react";
import { Icons } from "./components/Icons";
import { DashboardPage } from "./features/dashboard/DashboardPage";
import { ProductsPage } from "./features/products/ProductsPage";
import { RecipesPage } from "./features/recipes/RecipesPage";
import { SettingsPage } from "./features/settings/SettingsPage";
import { ShoppingPage } from "./features/shopping/ShoppingPage";
import { StockPage } from "./features/stock/StockPage";
import { TasksPage } from "./features/tasks/TasksPage";
import { paths } from "./paths";

export interface AppSection {
  path: string;
  /** i18n key of the navigation label. */
  labelKey: string;
  icon: () => ReactElement;
  page: ComponentType;
}

/**
 * The signed-in app's pages, in navigation order. `App` renders a route for
 * each and `Navigation` a link for each, so adding a page starts here (plus its
 * path in `paths.ts`).
 */
export const sections: readonly AppSection[] = [
  {
    path: paths.home,
    labelKey: "nav.home",
    icon: Icons.Dashboard,
    page: DashboardPage,
  },
  {
    path: paths.stock,
    labelKey: "nav.stock",
    icon: Icons.Stock,
    page: StockPage,
  },
  {
    path: paths.products,
    labelKey: "nav.products",
    icon: Icons.Products,
    page: ProductsPage,
  },
  {
    path: paths.shopping,
    labelKey: "nav.shopping",
    icon: Icons.Shopping,
    page: ShoppingPage,
  },
  {
    path: paths.recipes,
    labelKey: "nav.recipes",
    icon: Icons.Recipes,
    page: RecipesPage,
  },
  {
    path: paths.tasks,
    labelKey: "nav.tasks",
    icon: Icons.Tasks,
    page: TasksPage,
  },
  {
    path: paths.settings,
    labelKey: "nav.settings",
    icon: Icons.Settings,
    page: SettingsPage,
  },
];
