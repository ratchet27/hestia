import { HttpResponse, http } from "msw";
import { createStockEntry, wrapResponse } from "./data";
import { problem } from "./problem";

// Default success handlers: every GET a page issues on mount answers with an
// empty (or minimal) list, so a test only overrides what it asserts on.
export const handlers = [
  http.get("*/api/internal/v1/auth/me", () => problem(401, "UNAUTHENTICATED")),
  http.get("*/api/internal/v1/recipes", () =>
    HttpResponse.json({ data: [], meta: {} }),
  ),
  http.get("*/api/internal/v1/stocks/entries", () =>
    HttpResponse.json(wrapResponse([createStockEntry()])),
  ),
  http.get("*/api/internal/v1/stocks/expiring", () =>
    HttpResponse.json(wrapResponse([])),
  ),
  http.get("*/api/internal/v1/stocks", () =>
    HttpResponse.json(wrapResponse([])),
  ),
  http.get("*/api/internal/v1/locations", () =>
    HttpResponse.json(wrapResponse([])),
  ),
  http.get("*/api/internal/v1/products", () =>
    HttpResponse.json(wrapResponse([])),
  ),
  http.get("*/api/internal/v1/tasks", () =>
    HttpResponse.json(wrapResponse([])),
  ),
  http.get("*/api/internal/v1/chores", () =>
    HttpResponse.json(wrapResponse([])),
  ),
  http.get("*/api/internal/v1/categories", () =>
    HttpResponse.json(wrapResponse([])),
  ),
  http.get("*/api/internal/v1/shopping-list", () =>
    HttpResponse.json(wrapResponse([])),
  ),
  http.get("*/api/internal/v1/telegram/status", () =>
    HttpResponse.json({
      data: { configured: false, daily_summary_time: "09:00" },
    }),
  ),
];
