import { within } from "@testing-library/react";
import { HttpResponse, http } from "msw";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  createChoreResponse,
  createTaskResponse,
  wrapResponse,
} from "@/test/mocks/data";
import { problem } from "@/test/mocks/problem";
import { server } from "@/test/mocks/server";
import { render, screen, waitFor } from "@/test/utils";
import { TasksPage } from "./TasksPage";

describe("TasksPage", () => {
  // Local noon on a fixed day: day arithmetic must not depend on when CI runs.
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ["Date"] });
    vi.setSystemTime(new Date(2026, 2, 10, 12, 0));
  });
  afterEach(() => vi.useRealTimers());

  it("renders page title", async () => {
    render(<TasksPage />);
    await waitFor(() => {
      expect(screen.getByText("Задачи и дела")).toBeInTheDocument();
    });
  });

  it("renders loading state initially", () => {
    render(<TasksPage />);
    expect(screen.getByText("Загрузка...")).toBeInTheDocument();
  });

  it("renders error state when API fails", async () => {
    server.use(
      http.get("*/api/internal/v1/tasks", () =>
        problem(500, "INTERNAL_SERVER_ERROR"),
      ),
    );

    render(<TasksPage />);
    await waitFor(() => {
      expect(
        screen.getByText(
          "Не удалось загрузить данные. Проверьте подключение к серверу.",
        ),
      ).toBeInTheDocument();
    });
    // The error state is the one reaction: no toast on top of it.
    expect(
      screen.queryByText("Что-то пошло не так. Попробуйте ещё раз."),
    ).not.toBeInTheDocument();
  });

  it("renders tasks from API", async () => {
    const task = createTaskResponse({ name: "Купить молоко" });
    server.use(
      http.get("*/api/internal/v1/tasks", ({ request }) => {
        const url = new URL(request.url);
        const status = url.searchParams.get("status");
        if (status === "completed") return HttpResponse.json(wrapResponse([]));
        return HttpResponse.json(wrapResponse([task]));
      }),
    );

    render(<TasksPage />);
    await waitFor(() => {
      expect(screen.getByText("Купить молоко")).toBeInTheDocument();
    });
  });

  it("renders chores from API", async () => {
    const chore = createChoreResponse({ name: "Пылесосить" });
    server.use(
      http.get("*/api/internal/v1/chores", () =>
        HttpResponse.json(wrapResponse([chore])),
      ),
    );

    render(<TasksPage />);
    await waitFor(() => {
      expect(screen.getByText("Пылесосить")).toBeInTheDocument();
    });
  });

  it("shows priority badge on tasks", async () => {
    const task = createTaskResponse({
      name: "Urgent task",
      priority: "high",
    });
    server.use(
      http.get("*/api/internal/v1/tasks", ({ request }) => {
        const url = new URL(request.url);
        if (url.searchParams.get("status") === "completed")
          return HttpResponse.json(wrapResponse([]));
        return HttpResponse.json(wrapResponse([task]));
      }),
    );

    render(<TasksPage />);
    await waitFor(() => {
      expect(screen.getByText("Высокий")).toBeInTheDocument();
    });
  });

  it("opens create task modal when add button clicked", async () => {
    const { user } = render(<TasksPage />);
    await waitFor(() => {
      expect(screen.queryByText("Загрузка...")).not.toBeInTheDocument();
    });

    await user.click(screen.getByRole("button", { name: "Новая задача" }));

    expect(screen.getByText("Новая задача")).toBeInTheDocument();
  });

  it("opens create chore modal when add button clicked", async () => {
    const { user } = render(<TasksPage />);
    await waitFor(() => {
      expect(screen.queryByText("Загрузка...")).not.toBeInTheDocument();
    });

    await user.click(screen.getByRole("button", { name: "Новое дело" }));

    expect(screen.getByText("Новое дело")).toBeInTheDocument();
  });

  it("renders overdue chores under 'Просрочено' section heading", async () => {
    // Local-midnight arithmetic to match getDaysUntil (avoids timezone-boundary flakiness).
    const yesterday = new Date();
    yesterday.setHours(0, 0, 0, 0);
    yesterday.setDate(yesterday.getDate() - 1);

    const tomorrow = new Date();
    tomorrow.setHours(0, 0, 0, 0);
    tomorrow.setDate(tomorrow.getDate() + 3);

    const overdueChore = createChoreResponse({
      name: "Просроченное дело",
      next_due_at: yesterday.toISOString(),
    });
    const upcomingChore = createChoreResponse({
      name: "Предстоящее дело",
      next_due_at: tomorrow.toISOString(),
    });

    server.use(
      http.get("*/api/internal/v1/chores", () =>
        HttpResponse.json(wrapResponse([overdueChore, upcomingChore])),
      ),
    );

    render(<TasksPage />);
    const heading = await screen.findByRole("heading", { name: "Просрочено" });
    const section = heading.closest("div");
    expect(section).not.toBeNull();
    expect(
      within(section as HTMLElement).getByText("Просроченное дело"),
    ).toBeInTheDocument();
    expect(screen.getByText("Предстоящее дело")).toBeInTheDocument();
  });

  // TaskForm maps no server errors, so a 422 must still reach the user. Any
  // unhandled rejection from the failed mutation would fail this test run.
  it("toasts a 422 from the task form and keeps the editor open", async () => {
    server.use(
      http.post("*/api/internal/v1/tasks", () =>
        problem(422, "VALIDATION_ERROR", {
          errors: [{ property: "name", violation: "Too long" }],
        }),
      ),
    );
    const { user } = render(<TasksPage />);
    await waitFor(() => {
      expect(screen.queryByText("Загрузка...")).not.toBeInTheDocument();
    });

    await user.click(screen.getByRole("button", { name: "Новая задача" }));
    await user.type(screen.getByLabelText("Название"), "Купить хлеб");
    await user.click(screen.getByRole("button", { name: "Создать" }));

    expect(
      await screen.findByText("Проверьте введённые данные."),
    ).toBeInTheDocument();
    expect(screen.getAllByText("Проверьте введённые данные.")).toHaveLength(1);
    expect(screen.getByRole("button", { name: "Создать" })).toBeInTheDocument();
  });

  it("toasts a failed toggle once, without an unhandled rejection", async () => {
    const task = createTaskResponse({ id: "t-1", name: "Купить молоко" });
    server.use(
      http.get("*/api/internal/v1/tasks", ({ request }) => {
        const status = new URL(request.url).searchParams.get("status");
        return HttpResponse.json(
          wrapResponse(status === "completed" ? [] : [task]),
        );
      }),
      http.patch("*/api/internal/v1/tasks/t-1/done", () =>
        problem(404, "TASK_NOT_FOUND", { id: "t-1" }),
      ),
    );
    const { user } = render(<TasksPage />);
    await screen.findByText("Купить молоко");

    await user.click(
      screen.getByRole("button", { name: /Отметить выполненной/i }),
    );

    expect(await screen.findByText("Задача не найдена")).toBeInTheDocument();
    expect(screen.getAllByText("Задача не найдена")).toHaveLength(1);
  });
});
