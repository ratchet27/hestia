import {
  type DefaultOptions,
  MutationCache,
  QueryCache,
  QueryClient,
} from "@tanstack/react-query";
import { ApiError } from "./client";
import { reportError } from "./errors";

declare module "@tanstack/react-query" {
  interface Register {
    // `handlesError: true` = the caller reports this request's errors itself
    // (e.g. a form mapping 422s onto fields) and the global toast stays out.
    queryMeta: { handlesError?: boolean };
    mutationMeta: { handlesError?: boolean };
  }
}

// Exactly one reaction per failed request: this toast, unless the query or
// mutation opted out with `meta: { handlesError: true }`.
function onError(error: unknown, meta: { handlesError?: boolean } | undefined) {
  if (meta?.handlesError) return;
  // A 401 here is an expired session: apiFetch has already sent the browser to
  // /login, which is the reaction. (/auth/me and /auth/login, the two 401s it
  // does not redirect, are not TanStack-cached errors.)
  if (error instanceof ApiError && error.status === 401) return;
  reportError(error);
}

const PRODUCTION_DEFAULTS: DefaultOptions = {
  queries: {
    staleTime: 5 * 60 * 1000, // 5 minutes
    retry: (failureCount, error) => {
      // Don't retry on 4xx errors
      if (
        error instanceof ApiError &&
        error.status >= 400 &&
        error.status < 500
      ) {
        return false;
      }
      return failureCount < 1;
    },
    refetchOnWindowFocus: false,
  },
  mutations: {
    retry: 0,
  },
};

/** The app's QueryClient wiring; tests pass their own defaults (no retries). */
export function createQueryClient(
  defaultOptions: DefaultOptions = PRODUCTION_DEFAULTS,
): QueryClient {
  return new QueryClient({
    queryCache: new QueryCache({
      onError: (error, query) => onError(error, query.meta),
    }),
    mutationCache: new MutationCache({
      onError: (error, _variables, _context, mutation) =>
        onError(error, mutation.meta),
    }),
    defaultOptions,
  });
}

export const queryClient = createQueryClient();
