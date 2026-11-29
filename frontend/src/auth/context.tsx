import { useQuery, useQueryClient } from "@tanstack/react-query";
import { createContext, type ReactElement, type ReactNode } from "react";
import { ApiError } from "../api/client";
import type { UserResponse } from "../api/generated/models";
import * as authApi from "../api/queries/auth";
import { queryKeys } from "../api/queries/keys";

export interface AuthContextValue {
  user: UserResponse | null;
  isLoading: boolean;
  /** The session check failed for a reason other than "not signed in" (5xx, network). */
  isError: boolean;
  /** Re-run the session check after `isError`. */
  retry: () => void;
  login: (username: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
}

export const AuthContext = createContext<AuthContextValue | null>(null);

interface AuthProviderProps {
  children: ReactNode;
}

export function AuthProvider({ children }: AuthProviderProps): ReactElement {
  const queryClient = useQueryClient();

  // The session is a query like any other: TanStack owns the loading flag,
  // request cancellation and dedup. Only a 401 from /auth/me means "anonymous"
  // and resolves to null; any other failure (5xx, network) stays an error, so
  // ProtectedRoute shows a retry screen instead of sending a signed-in user to
  // the login page. That screen is the one reaction, so no global toast.
  const {
    data: user = null,
    isLoading,
    isError,
    refetch,
  } = useQuery({
    queryKey: queryKeys.auth.me,
    meta: { handlesError: true },
    queryFn: async (): Promise<UserResponse | null> => {
      try {
        return await authApi.fetchCurrentUser();
      } catch (error) {
        if (error instanceof ApiError && error.status === 401) {
          return null;
        }
        throw error;
      }
    },
    staleTime: Infinity,
    retry: false,
  });

  const login = async (username: string, password: string): Promise<void> => {
    // Primes the XSRF-TOKEN cookie the login POST must echo; a failure here
    // surfaces as a 403 on the login call itself.
    try {
      await authApi.fetchCsrfCookie();
    } catch {
      // ignore
    }

    const me = await authApi.login(username, password);
    queryClient.setQueryData(queryKeys.auth.me, me);
  };

  const logout = async (): Promise<void> => {
    try {
      await authApi.logout();
    } catch {
      // The cookie is gone either way; the UI treats the user as signed out.
    }
    queryClient.setQueryData(queryKeys.auth.me, null);
    queryClient.removeQueries({ predicate: (q) => q.queryKey[0] !== "auth" });
  };

  return (
    <AuthContext.Provider
      value={{
        user,
        isLoading,
        isError,
        retry: () => void refetch(),
        login,
        logout,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}
