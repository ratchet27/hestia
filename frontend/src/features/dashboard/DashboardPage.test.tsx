import { HttpResponse, http } from "msw";
import { describe, expect, it } from "vitest";
import {
  createChoreResponse,
  createExpiringEntry,
  createShoppingItem,
  createStockEntry,
  createStockLevel,
  wrapResponse,
} from "@/test/mocks/data";
import { problem } from "@/test/mocks/problem";
import { server } from "@/test/mocks/server";
import { render, screen } from "@/test/utils";
import { DashboardPage } from "./DashboardPage";

describe("DashboardPage", () => {
  function setupMocks({
    stockEntries = [],
    lowStock = [],
    shoppingItems = [],
    expiringItems = [],
  }: {
    stockEntries?: ReturnType<typeof createStockEntry>[];
    lowStock?: ReturnType<typeof createStockLevel>[];
    shoppingItems?: ReturnType<typeof createShoppingItem>[];
    expiringItems?: ReturnType<typeof createExpiringEntry>[];
  } = {}) {
    server.use(
      http.get("*/api/internal/v1/stocks/entries", () =>
        HttpResponse.json(wrapResponse(stockEntries)),
      ),
      http.get("*/api/internal/v1/stocks", ({ request }) =>
        // The dashboard asks the server for the low ones; it filters nothing itself.
        new URL(request.url).searchParams.get("low_stock") === "true"
          ? HttpResponse.json(wrapResponse(lowStock))
          : HttpResponse.json(wrapResponse([]), { status: 400 }),
      ),
      http.get("*/api/internal/v1/shopping-list", () =>
        HttpResponse.json(wrapResponse(shoppingItems)),
      ),
      http.get("*/api/internal/v1/stocks/expiring", () =>
        HttpResponse.json(wrapResponse(expiringItems)),
      ),
    );
  }

  it("displays stock count card", async () => {
    setupMocks({
      stockEntries: [
        createStockEntry(),
        createStockEntry(),
        createStockEntry(),
      ],
    });

    render(<DashboardPage />);

    // Should show 3 stock items
    expect(await screen.findByText("3")).toBeInTheDocument();
  });

  it("displays shopping count card", async () => {
    setupMocks({
      shoppingItems: [
        createShoppingItem({ done: false }),
        createShoppingItem({ done: false }),
        createShoppingItem({ done: true }), // Done items not counted
      ],
    });

    render(<DashboardPage />);

    // Should show 2 active shopping items
    expect(await screen.findByText("2")).toBeInTheDocument();
  });

  it("displays expiring items section", async () => {
    setupMocks({
      expiringItems: [
        createExpiringEntry({
          product: { name: "Йогурт" },
          days_until_expiry: 1,
        }),
      ],
    });

    render(<DashboardPage />);

    expect(await screen.findByText("Йогурт")).toBeInTheDocument();
  });

  it("lists the low stock levels the server reports, as reported", async () => {
    setupMocks({
      lowStock: [
        createStockLevel({
          product: { name: "Молоко" },
          total_quantity: 0,
          min_stock: 3,
          deficit: 3,
        }),
        createStockLevel({
          product: { name: "Хлеб" },
          total_quantity: 1,
          min_stock: 2,
          deficit: 1,
        }),
      ],
    });

    render(<DashboardPage />);

    expect(await screen.findByText("Молоко")).toBeInTheDocument();
    expect(screen.getByText("Хлеб")).toBeInTheDocument();
    expect(screen.getByText("Мин: 3")).toBeInTheDocument();
    expect(screen.getByText("Осталось: 0")).toBeInTheDocument();
    expect(screen.getByText("Мин: 2")).toBeInTheDocument();
    expect(screen.getByText("Осталось: 1")).toBeInTheDocument();
  });

  it("navigates to stock page on click", async () => {
    setupMocks({
      expiringItems: [createExpiringEntry({ product: { name: "Йогурт" } })],
    });

    const { user } = render(<DashboardPage />);

    // Wait for data to load
    await screen.findByText("Йогурт");

    await user.click(screen.getByText(/Все запасы/i));

    // The test renderer uses BrowserRouter, so navigation lands in jsdom's URL.
    expect(window.location.pathname).toBe("/stock");
  });

  it("clicking Выполнено button fires POST to mark chore done", async () => {
    const chore = createChoreResponse({
      id: "chore-test-1",
      name: "Помыть полы",
      // overdue, so it is in "to do today"
      next_due_date: "2026-03-01",
      days_until_due: -9,
    });

    let markDoneHit = false;

    server.use(
      http.get("*/api/internal/v1/chores", () =>
        HttpResponse.json(wrapResponse([chore])),
      ),
      http.get("*/api/internal/v1/shopping-list", () =>
        HttpResponse.json(wrapResponse([])),
      ),
      http.post(`*/api/internal/v1/chores/${chore.id}/done`, () => {
        markDoneHit = true;
        return HttpResponse.json(wrapResponse(chore));
      }),
    );

    const { user } = render(<DashboardPage />);

    // Wait for the chore to appear in the today section
    await screen.findByText("Помыть полы");

    // Click the Выполнено button
    const doneButton = screen.getByRole("button", { name: /Выполнено/i });
    await user.click(doneButton);

    // Verify the POST was hit
    await expect.poll(() => markDoneHit).toBe(true);
  });

  it("lists overdue and due-today chores under today, not upcoming ones", async () => {
    setupMocks();
    server.use(
      http.get("*/api/internal/v1/chores", () =>
        HttpResponse.json(
          wrapResponse([
            createChoreResponse({ name: "Просроченное", days_until_due: -2 }),
            createChoreResponse({ name: "Сегодняшнее", days_until_due: 0 }),
            createChoreResponse({ name: "Завтрашнее", days_until_due: 1 }),
          ]),
        ),
      ),
    );

    render(<DashboardPage />);

    expect(await screen.findByText("Просроченное")).toBeInTheDocument();
    expect(screen.getByText("Сегодняшнее")).toBeInTheDocument();
    expect(screen.queryByText("Завтрашнее")).not.toBeInTheDocument();
  });

  it("asks for expiring stock with the backend's default window", async () => {
    let requestedDays: string | null = "unset";
    setupMocks();
    server.use(
      http.get("*/api/internal/v1/stocks/expiring", ({ request }) => {
        requestedDays = new URL(request.url).searchParams.get("days");
        return HttpResponse.json(wrapResponse([]));
      }),
    );

    render(<DashboardPage />);

    // Let every dashboard query settle before asserting (no updates after the test).
    expect(await screen.findByText("Всё в порядке!")).toBeInTheDocument();
    expect(await screen.findByText("Всего достаточно!")).toBeInTheDocument();
    expect(await screen.findByText("Нет активных задач")).toBeInTheDocument();
    expect(await screen.findByText("На сегодня дел нет!")).toBeInTheDocument();
    expect(requestedDays).toBeNull();
  });
  it("shows placeholders, not zeros or 'all good', until the data arrives", async () => {
    const never = http.get("*/api/internal/v1/*", () => new Promise(() => {}));
    server.use(never);

    render(<DashboardPage />);

    // 4 stat tiles + 4 panels are still loading.
    expect(screen.getAllByRole("status")).toHaveLength(8);
    expect(screen.queryByText("0")).not.toBeInTheDocument();
    expect(screen.queryByText("Всё в порядке!")).not.toBeInTheDocument();
    expect(screen.queryByText("На сегодня дел нет!")).not.toBeInTheDocument();
  });

  it("shows an error state, not zeros, for what failed, with no toast", async () => {
    setupMocks({ stockEntries: [createStockEntry(), createStockEntry()] });
    server.use(
      http.get("*/api/internal/v1/stocks/expiring", () =>
        problem(500, "INTERNAL_ERROR"),
      ),
    );

    render(<DashboardPage />);

    // The expiring stat tile and its panel fail; the stock tile still loads.
    expect(await screen.findByText("2")).toBeInTheDocument();
    const failed = await screen.findAllByText(
      "Не удалось загрузить данные. Проверьте подключение к серверу.",
    );
    expect(failed).toHaveLength(1);
    expect(screen.getByText("–")).toBeInTheDocument();
    expect(screen.queryByText("Всё в порядке!")).not.toBeInTheDocument();
    // The error box is the one reaction: the global toast stays out.
    expect(
      screen.queryByText("Что-то пошло не так. Попробуйте ещё раз."),
    ).not.toBeInTheDocument();
  });
});
