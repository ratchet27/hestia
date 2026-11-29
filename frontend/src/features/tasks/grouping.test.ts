import { describe, expect, it } from "vitest";
import { createChoreResponse, createTaskResponse } from "@/test/mocks/data";
import { groupChores, groupTasks } from "./grouping";

// Grouping reads the server's days_until_due (household days); no clock is involved.

describe("groupChores", () => {
  it("splits overdue from upcoming by days_until_due", () => {
    const overdue = createChoreResponse({ id: "c1", days_until_due: -1 });
    const today = createChoreResponse({ id: "c2", days_until_due: 0 });
    const later = createChoreResponse({ id: "c3", days_until_due: 3 });

    const result = groupChores([overdue, today, later]);

    expect(result.overdue.map((c) => c.id)).toEqual(["c1"]);
    expect(result.upcoming.map((c) => c.id)).toEqual(["c2", "c3"]);
  });
});

describe("groupTasks", () => {
  it("splits overdue, active, and completed", () => {
    const overdue = createTaskResponse({
      id: "t1",
      due_date: "2026-03-08",
      days_until_due: -2,
      done: false,
    });
    const active = createTaskResponse({
      id: "t2",
      due_date: "2026-03-12",
      days_until_due: 2,
      done: false,
    });
    const noDue = createTaskResponse({
      id: "t3",
      due_date: null,
      days_until_due: null,
      done: false,
    });
    const done = createTaskResponse({ id: "t4", done: true });

    const result = groupTasks([overdue, active, noDue], [done]);

    expect(result.overdue.map((t) => t.id)).toEqual(["t1"]);
    expect(result.active.map((t) => t.id)).toEqual(["t2", "t3"]);
    expect(result.completed.map((t) => t.id)).toEqual(["t4"]);
  });

  it("treats a task due today as active, not overdue", () => {
    const dueToday = createTaskResponse({
      id: "t1",
      due_date: "2026-03-10",
      days_until_due: 0,
      done: false,
    });

    const result = groupTasks([dueToday], []);

    expect(result.overdue).toEqual([]);
    expect(result.active.map((t) => t.id)).toEqual(["t1"]);
  });
});
