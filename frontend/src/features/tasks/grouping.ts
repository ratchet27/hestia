import type { ChoreResponse, TaskResponse } from "../../api/generated/models";

interface GroupedChores {
  overdue: ChoreResponse[];
  upcoming: ChoreResponse[];
}

interface GroupedTasks {
  overdue: TaskResponse[];
  active: TaskResponse[];
  completed: TaskResponse[];
}

// "Overdue" is a negative days_until_due, which the backend counts in household calendar
// days (HouseholdCalendar). No day arithmetic here: the browser's timezone is irrelevant.
export function groupChores(chores: ChoreResponse[]): GroupedChores {
  const overdue: ChoreResponse[] = [];
  const upcoming: ChoreResponse[] = [];

  for (const chore of chores) {
    if (chore.days_until_due < 0) {
      overdue.push(chore);
    } else {
      upcoming.push(chore);
    }
  }

  return { overdue, upcoming };
}

export function groupTasks(
  activeTasks: TaskResponse[],
  completedTasks: TaskResponse[],
): GroupedTasks {
  const overdue: TaskResponse[] = [];
  const active: TaskResponse[] = [];

  for (const task of activeTasks) {
    if (task.days_until_due != null && task.days_until_due < 0) {
      overdue.push(task);
    } else {
      active.push(task);
    }
  }

  return { overdue, active, completed: completedTasks };
}
