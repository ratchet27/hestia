import { type ReactElement, useState } from "react";
import toast from "react-hot-toast";
import { useTranslation } from "react-i18next";
import type { ChoreResponse, TaskResponse } from "../../api/generated/models";
import {
  useChores,
  useCreateChore,
  useDeleteChore,
  useMarkChoreDone,
  useUpdateChore,
} from "../../api/queries/chores";
import {
  useCreateTask,
  useDeleteTask,
  useTasks,
  useToggleTaskDone,
  useUpdateTask,
} from "../../api/queries/tasks";
import { Modal } from "../../components/Modal";
import { PageHeader } from "../../components/PageHeader";
import { QueryState } from "../../components/QueryState";
import { Button } from "../../components/ui/Button";
import { ChoreCard } from "./components/ChoreCard";
import { ChoreForm, type ChoreFormValues } from "./components/ChoreForm";
import { TaskCard } from "./components/TaskCard";
import { TaskForm, type TaskFormValues } from "./components/TaskForm";
import { groupChores, groupTasks } from "./grouping";

// Exactly one editor can be open; `task`/`chore` undefined means "create".
type Editor =
  | { type: "none" }
  | { type: "task"; task?: TaskResponse }
  | { type: "chore"; chore?: ChoreResponse };

function ColumnHeader({
  title,
  addLabel,
  createTitle,
  onAdd,
}: {
  title: string;
  addLabel: string;
  createTitle: string;
  onAdd: () => void;
}): ReactElement {
  return (
    <div className="flex items-center justify-between mb-4">
      <h3 className="text-xl font-semibold text-stone-800">{title}</h3>
      <Button variant="link" onClick={onAdd} aria-label={createTitle}>
        + {addLabel}
      </Button>
    </div>
  );
}

// An "overdue" group and the rest. The rest only gets a sub-heading when there
// is an overdue group above it to tell it apart from.
function CardGroups<T extends { id: string }>({
  overdue,
  rest,
  overdueLabel,
  restLabel,
  renderItem,
}: {
  overdue: T[];
  rest: T[];
  overdueLabel: string;
  restLabel: string;
  renderItem: (item: T) => ReactElement;
}): ReactElement {
  const { t } = useTranslation();
  return (
    <div className="space-y-4">
      {overdue.length > 0 && (
        <div className="space-y-3">
          <h4 className="text-sm font-medium text-red-600">{overdueLabel}</h4>
          {overdue.map(renderItem)}
        </div>
      )}
      {rest.length > 0 && (
        <div className="space-y-3">
          {overdue.length > 0 && (
            <h4 className="text-sm font-medium text-stone-500">{restLabel}</h4>
          )}
          {rest.map(renderItem)}
        </div>
      )}
      {overdue.length === 0 && rest.length === 0 && (
        <p className="text-stone-500 text-sm">{t("common.noItems")}</p>
      )}
    </div>
  );
}

export function TasksPage(): ReactElement {
  const { t } = useTranslation();

  const {
    data: activeTasks = [],
    isLoading: tasksLoading,
    isError: tasksError,
  } = useTasks("active", { handlesError: true }); // rendered as the error state below
  const { data: completedTasks = [], isError: completedError } = useTasks(
    "completed",
    { handlesError: true }, // rendered as the error state below
  );
  const {
    data: chores = [],
    isLoading: choresLoading,
    isError: choresError,
  } = useChores({ handlesError: true }); // rendered as the error state below

  const createTask = useCreateTask();
  const updateTask = useUpdateTask();
  const deleteTask = useDeleteTask();
  const toggleTaskDone = useToggleTaskDone();
  const createChore = useCreateChore();
  const updateChore = useUpdateChore();
  const deleteChore = useDeleteChore();
  const markChoreDone = useMarkChoreDone();

  const [editor, setEditor] = useState<Editor>({ type: "none" });
  const close = () => setEditor({ type: "none" });

  // mutate + onSuccess: a failed request gets the global toast and the editor
  // stays open; nothing here awaits, so nothing can reject unhandled.
  const saveTask = (data: TaskFormValues): void => {
    const payload = {
      name: data.name,
      due_date: data.due_date || undefined,
      priority: data.priority,
    };
    if (editor.type === "task" && editor.task) {
      updateTask.mutate(
        { id: editor.task.id, data: payload },
        {
          onSuccess: () => {
            toast.success(t("tasks.items.form.updated"));
            close();
          },
        },
      );
    } else {
      createTask.mutate(payload, {
        onSuccess: () => {
          toast.success(t("tasks.items.form.created"));
          close();
        },
      });
    }
  };

  const removeTask = (): void => {
    if (editor.type !== "task" || !editor.task) return;
    deleteTask.mutate(editor.task.id, {
      onSuccess: () => {
        toast.success(t("tasks.items.form.deleted"));
        close();
      },
    });
  };

  const saveChore = (data: ChoreFormValues): void => {
    const payload = {
      name: data.name,
      schedule_type: data.schedule_type,
      schedule_value: Number.parseInt(data.schedule_value, 10),
      assignee: data.assignee || undefined,
    };
    if (editor.type === "chore" && editor.chore) {
      updateChore.mutate(
        { id: editor.chore.id, data: payload },
        {
          onSuccess: () => {
            toast.success(t("tasks.chores.form.updated"));
            close();
          },
        },
      );
    } else {
      createChore.mutate(payload, {
        onSuccess: () => {
          toast.success(t("tasks.chores.form.created"));
          close();
        },
      });
    }
  };

  const removeChore = (): void => {
    if (editor.type !== "chore" || !editor.chore) return;
    deleteChore.mutate(editor.chore.id, {
      onSuccess: () => {
        toast.success(t("tasks.chores.form.deleted"));
        close();
      },
    });
  };

  const handleToggleTaskDone = (id: string): void => {
    toggleTaskDone.mutate(id, {
      onSuccess: () => toast.success(t("tasks.items.form.toggled")),
    });
  };

  const handleMarkChoreDone = (id: string): void => {
    markChoreDone.mutate(id, {
      onSuccess: () => toast.success(t("tasks.chores.form.markedDone")),
    });
  };

  const isLoading = tasksLoading || choresLoading;
  const isError = tasksError || completedError || choresError;
  const choreGroups = groupChores(chores);
  const taskGroups = groupTasks(activeTasks, completedTasks);

  const openTask = (task?: TaskResponse) => setEditor({ type: "task", task });
  const openChore = (chore?: ChoreResponse) =>
    setEditor({ type: "chore", chore });

  return (
    <div className="p-8">
      <PageHeader title={t("tasks.title")} subtitle={t("tasks.subtitle")} />

      <QueryState
        isLoading={isLoading}
        isError={isError}
        errorMessage={t("tasks.errors.loadFailed")}
      >
        <div className="grid grid-cols-2 gap-6">
          <div>
            <ColumnHeader
              title={t("tasks.chores.title")}
              addLabel={t("tasks.chores.add")}
              createTitle={t("tasks.chores.form.createTitle")}
              onAdd={() => openChore()}
            />
            <CardGroups
              overdue={choreGroups.overdue}
              rest={choreGroups.upcoming}
              overdueLabel={t("tasks.chores.sections.overdue")}
              restLabel={t("tasks.chores.sections.upcoming")}
              renderItem={(chore) => (
                <ChoreCard
                  key={chore.id}
                  chore={chore}
                  onMarkDone={handleMarkChoreDone}
                  onClick={openChore}
                />
              )}
            />
          </div>

          <div>
            <ColumnHeader
              title={t("tasks.items.title")}
              addLabel={t("tasks.items.add")}
              createTitle={t("tasks.items.form.createTitle")}
              onAdd={() => openTask()}
            />
            <CardGroups
              overdue={taskGroups.overdue}
              rest={taskGroups.active}
              overdueLabel={t("tasks.items.sections.overdue")}
              restLabel={t("tasks.items.sections.active")}
              renderItem={(task) => (
                <TaskCard
                  key={task.id}
                  task={task}
                  onToggleDone={handleToggleTaskDone}
                  onClick={openTask}
                />
              )}
            />

            {completedTasks.length > 0 && (
              <div className="mt-6">
                <h4 className="text-sm font-medium text-stone-500 mb-3">
                  {t("tasks.items.completed")}
                </h4>
                <div className="space-y-2 opacity-60">
                  {completedTasks.map((task) => (
                    <TaskCard
                      key={task.id}
                      task={task}
                      onToggleDone={handleToggleTaskDone}
                      onClick={openTask}
                    />
                  ))}
                </div>
              </div>
            )}
          </div>
        </div>
      </QueryState>

      {editor.type === "task" && (
        <Modal
          title={
            editor.task
              ? t("tasks.items.form.editTitle")
              : t("tasks.items.form.createTitle")
          }
          onClose={close}
        >
          <TaskForm
            task={editor.task}
            onSubmit={saveTask}
            onCancel={close}
            onDelete={editor.task ? removeTask : undefined}
            isSubmitting={createTask.isPending || updateTask.isPending}
            isDeleting={deleteTask.isPending}
          />
        </Modal>
      )}

      {editor.type === "chore" && (
        <Modal
          title={
            editor.chore
              ? t("tasks.chores.form.editTitle")
              : t("tasks.chores.form.createTitle")
          }
          onClose={close}
        >
          <ChoreForm
            chore={editor.chore}
            onSubmit={saveChore}
            onCancel={close}
            onDelete={editor.chore ? removeChore : undefined}
            isSubmitting={createChore.isPending || updateChore.isPending}
            isDeleting={deleteChore.isPending}
          />
        </Modal>
      )}
    </div>
  );
}
