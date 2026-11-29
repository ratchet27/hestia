import {
  type QueryMeta,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";
import {
  deleteApiChoresDelete,
  getApiChoresList,
  postApiChoresCreate,
  postApiChoresDone,
  putApiChoresUpdate,
} from "../generated/chores/chores";
import type { SaveChoreRequest } from "../generated/models";
import { invalidateAfter } from "./invalidation";
import { queryKeys } from "./keys";
import { unwrap } from "./unwrap";

/** Pass `{ handlesError: true }` when the caller renders this query's error itself. */
export function useChores(meta?: QueryMeta) {
  return useQuery({
    meta,
    queryKey: queryKeys.chores.list(),
    queryFn: async () => unwrap(await getApiChoresList()),
  });
}

export function useCreateChore() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (data: SaveChoreRequest) =>
      unwrap(await postApiChoresCreate(data)),
    onSuccess: () => {
      invalidateAfter(queryClient, "chores");
    },
  });
}

export function useUpdateChore() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, data }: { id: string; data: SaveChoreRequest }) =>
      unwrap(await putApiChoresUpdate(id, data)),
    onSuccess: () => {
      invalidateAfter(queryClient, "chores");
    },
  });
}

export function useDeleteChore() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: string) => {
      await deleteApiChoresDelete(id);
    },
    onSuccess: () => {
      invalidateAfter(queryClient, "chores");
    },
  });
}

export function useMarkChoreDone() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: string) => unwrap(await postApiChoresDone(id)),
    onSuccess: () => {
      invalidateAfter(queryClient, "chores");
    },
  });
}
