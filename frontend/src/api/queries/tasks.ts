import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { SaveTaskRequest, TaskListStatus } from "../generated/models";
import {
  deleteApiTasksDelete,
  getApiTasksList,
  patchApiTasksDone,
  postApiTasksCreate,
  putApiTasksUpdate,
} from "../generated/tasks/tasks";
import { invalidateAfter } from "./invalidation";
import { queryKeys } from "./keys";
import { unwrap } from "./unwrap";

export function useTasks(status: TaskListStatus = "active") {
  return useQuery({
    queryKey: queryKeys.tasks.list(status),
    queryFn: async () => unwrap(await getApiTasksList({ status })),
  });
}

export function useCreateTask() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (data: SaveTaskRequest) =>
      unwrap(await postApiTasksCreate(data)),
    onSuccess: () => {
      invalidateAfter(queryClient, "tasks");
    },
  });
}

export function useUpdateTask() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, data }: { id: string; data: SaveTaskRequest }) =>
      unwrap(await putApiTasksUpdate(id, data)),
    onSuccess: () => {
      invalidateAfter(queryClient, "tasks");
    },
  });
}

export function useDeleteTask() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: string) => {
      await deleteApiTasksDelete(id);
    },
    onSuccess: () => {
      invalidateAfter(queryClient, "tasks");
    },
  });
}

export function useToggleTaskDone() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: string) => unwrap(await patchApiTasksDone(id)),
    onSuccess: () => {
      invalidateAfter(queryClient, "tasks");
    },
  });
}
