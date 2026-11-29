import { HttpResponse, http } from "msw";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  createChoreResponse,
  createExpiringEntry,
  createShoppingItem,
  createStockEntry,
  createStockLevel,
  wrapResponse,
} from "@/test/mocks/data";
import { server } from "@/test/mocks/server";
import { render, screen } from "@/test/utils";
import { DashboardPage } from "./DashboardPage";

describe("DashboardPage", () => {
  // Local noon on a fixed day: day arithmetic must not depend on when CI runs.
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ["Date"] });
    vi.setSystemTime(new Date(2026, 2, 10, 12, 0));
  });
  afterEach(() => vi.useRealTimers());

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
      // before the fixed clock (2026-03-10), so getDaysUntil <= 0: a today-chore
      next_due_at: "2026-03-01T00:00:00+00:00",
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
});
