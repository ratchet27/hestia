import type { ReactElement, ReactNode } from "react";
import { useTranslation } from "react-i18next";
import { useNavigate } from "react-router-dom";
import { useChores, useMarkChoreDone } from "../../api/queries/chores";
import { useShoppingList } from "../../api/queries/shoppingList";
import {
  useExpiringStock,
  useLowStock,
  useStockEntries,
} from "../../api/queries/stocks";
import { useTasks } from "../../api/queries/tasks";
import { Icons } from "../../components/Icons";
import { QueryState } from "../../components/QueryState";
import { Button } from "../../components/ui/Button";
import { Card } from "../../components/ui/Card";
import { formatShortDate } from "../../lib/dates";
import { getExpiryStatus, getRelativeExpiryText } from "../../lib/expiryStatus";
import { entryQuantity } from "../../lib/quantity";
import { paths } from "../../paths";

// Every panel renders its own loading and error state, so none of these
// queries also toasts.
const HANDLED = { handlesError: true };

interface QueryFlags {
  isLoading: boolean;
  isError: boolean;
}

function StatValue({
  query,
  value,
  className,
}: {
  query: QueryFlags;
  value: number;
  className: string;
}): ReactElement {
  const { t } = useTranslation();
  return (
    <div className={`text-3xl font-bold ${className}`}>
      {query.isLoading ? (
        <span
          role="status"
          aria-label={t("common.loading")}
          className="inline-block h-9 w-12 animate-pulse rounded bg-stone-200 align-top"
        />
      ) : query.isError ? (
        "–"
      ) : (
        value
      )}
    </div>
  );
}

function Panel({
  title,
  actionLabel,
  actionTo,
  query,
  children,
}: {
  title: ReactNode;
  actionLabel: string;
  actionTo: string;
  query: QueryFlags;
  children: ReactNode;
}): ReactElement {
  const navigate = useNavigate();
  return (
    <Card>
      <div className="p-4 border-b border-stone-100 flex items-center justify-between">
        <h3 className="font-semibold text-stone-800 flex items-center gap-2">
          {title}
        </h3>
        <Button variant="link" onClick={() => navigate(actionTo)}>
          {actionLabel}
        </Button>
      </div>
      <div className="p-4">
        <QueryState isLoading={query.isLoading} isError={query.isError}>
          {children}
        </QueryState>
      </div>
    </Card>
  );
}

export function DashboardPage(): ReactElement {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const stockQuery = useStockEntries(undefined, HANDLED);
  const expiringQuery = useExpiringStock(undefined, HANDLED);
  const shoppingQuery = useShoppingList(HANDLED);
  const choresQuery = useChores(HANDLED);
  const tasksQuery = useTasks("active", HANDLED);
  const lowStockQuery = useLowStock(HANDLED);
  const markChoreDone = useMarkChoreDone();

  const { data: stockEntries = [] } = stockQuery;
  const { data: expiringItems = [] } = expiringQuery;
  const { data: shoppingList = [] } = shoppingQuery;
  const { data: chores = [] } = choresQuery;
  const { data: tasks = [] } = tasksQuery;
  const { data: lowStockItems = [] } = lowStockQuery;

  // "To do today" includes the overdue ones (they still need doing today); the tasks page
  // shows the same chores split into overdue (< 0) and upcoming.
  const todayChores = chores.filter((c) => c.days_until_due <= 0);
  const upcomingTasks = tasks.filter((t) => !t.done).slice(0, 3);
  const shoppingCount = shoppingList.filter((i) => !i.done).length;

  return (
    <div className="p-8">
      <div className="mb-8">
        <h2 className="text-3xl font-bold text-stone-800">
          {t("dashboard.welcome")}
        </h2>
        <p className="text-stone-500 mt-1">{t("dashboard.subtitle")}</p>
      </div>

      <div className="grid grid-cols-4 gap-4 mb-8">
        <Card className="p-5">
          <StatValue
            query={stockQuery}
            value={stockEntries.length}
            className="text-stone-800"
          />
          <div className="text-sm text-stone-500">
            {t("dashboard.stockItems")}
          </div>
        </Card>
        <button
          type="button"
          className="bg-white rounded-xl p-5 shadow-sm border border-stone-200 cursor-pointer hover:border-amber-400 transition-colors text-left"
          onClick={() => navigate(paths.shopping)}
        >
          <StatValue
            query={shoppingQuery}
            value={shoppingCount}
            className="text-amber-600"
          />
          <div className="text-sm text-stone-500">
            {t("dashboard.shoppingItems")}
          </div>
        </button>
        <Card className="p-5">
          <StatValue
            query={expiringQuery}
            value={expiringItems.length}
            className="text-red-500"
          />
          <div className="text-sm text-stone-500">
            {t("dashboard.expiringItems")}
          </div>
        </Card>
        <Card className="p-5">
          <StatValue
            query={choresQuery}
            value={todayChores.length}
            className="text-blue-500"
          />
          <div className="text-sm text-stone-500">
            {t("dashboard.todayTasks")}
          </div>
        </Card>
      </div>

      <div className="grid grid-cols-2 gap-6">
        <Panel
          title={
            <>
              <span className="text-red-500">
                <Icons.Warning />
              </span>
              {t("dashboard.expiringProducts")}
            </>
          }
          actionLabel={t("dashboard.viewAllStock")}
          actionTo={paths.stock}
          query={expiringQuery}
        >
          {expiringItems.length === 0 ? (
            <p className="text-stone-500 text-sm">{t("dashboard.allGood")}</p>
          ) : (
            <div className="space-y-3">
              {expiringItems.slice(0, 5).map((item) => {
                const status = getExpiryStatus(item.days_until_expiry);
                return (
                  <div
                    key={item.id}
                    className="flex items-center justify-between"
                  >
                    <div>
                      <p className="font-medium text-stone-800">
                        {item.product.name}
                      </p>
                      <p className="text-sm text-stone-500">
                        {entryQuantity(t, item.product.unit)} ·{" "}
                        {item.location.name}
                      </p>
                    </div>
                    <span
                      className={`px-3 py-1 rounded-full text-sm font-medium ${
                        status === "expired"
                          ? "bg-red-100 text-red-700"
                          : status === "today"
                            ? "bg-orange-100 text-orange-700"
                            : "bg-yellow-100 text-yellow-700"
                      }`}
                    >
                      {getRelativeExpiryText(item.days_until_expiry, t)}
                    </span>
                  </div>
                );
              })}
            </div>
          )}
        </Panel>

        <Panel
          title={t("dashboard.lowStock")}
          actionLabel={t("dashboard.viewAllProducts")}
          actionTo={paths.products}
          query={lowStockQuery}
        >
          {lowStockItems.length === 0 ? (
            <p className="text-stone-500 text-sm">
              {t("dashboard.enoughStock")}
            </p>
          ) : (
            <div className="space-y-3">
              {lowStockItems.map((item) => (
                <div
                  key={item.product.id}
                  className="flex items-center justify-between"
                >
                  <div>
                    <p className="font-medium text-stone-800">
                      {item.product.name}
                    </p>
                    <p className="text-sm text-stone-500">
                      {t("dashboard.min")}
                      {item.min_stock}
                    </p>
                  </div>
                  <span className="px-3 py-1 rounded-full text-sm font-medium bg-amber-100 text-amber-700">
                    {t("dashboard.remaining")}
                    {item.total_quantity}
                  </span>
                </div>
              ))}
            </div>
          )}
        </Panel>

        <Panel
          title={t("dashboard.todayTasksSection")}
          actionLabel={t("dashboard.viewAllTasks")}
          actionTo={paths.tasks}
          query={choresQuery}
        >
          {todayChores.length === 0 ? (
            <p className="text-stone-500 text-sm">
              {t("dashboard.noTasksToday")}
            </p>
          ) : (
            <div className="space-y-3">
              {todayChores.map((chore) => (
                <div
                  key={chore.id}
                  className="flex items-center justify-between"
                >
                  <p className="font-medium text-stone-800">{chore.name}</p>
                  <Button
                    variant="success"
                    size="sm"
                    onClick={() => markChoreDone.mutate(chore.id)}
                    disabled={markChoreDone.isPending}
                  >
                    {t("dashboard.completed")}
                  </Button>
                </div>
              ))}
            </div>
          )}
        </Panel>

        <Panel
          title={t("dashboard.upcomingTasks")}
          actionLabel={t("dashboard.viewAllTasks")}
          actionTo={paths.tasks}
          query={tasksQuery}
        >
          {upcomingTasks.length === 0 ? (
            <p className="text-stone-500 text-sm">
              {t("dashboard.noActiveTasks")}
            </p>
          ) : (
            <div className="space-y-3">
              {upcomingTasks.map((task) => (
                <div
                  key={task.id}
                  className="flex items-center justify-between"
                >
                  <p className="font-medium text-stone-800">{task.name}</p>
                  <span className="text-sm text-stone-500">
                    {formatShortDate(task.due_date ?? null)}
                  </span>
                </div>
              ))}
            </div>
          )}
        </Panel>
      </div>
    </div>
  );
}
