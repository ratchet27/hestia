import { useQuery, useQueryClient } from "@tanstack/react-query";
import { createContext, type ReactElement, type ReactNode } from "react";
import type { UserResponse } from "../api/generated/models";
import * as authApi from "../api/queries/auth";
import { queryKeys } from "../api/queries/keys";

export interface AuthContextValue {
  user: UserResponse | null;
  isLoading: boolean;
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
  // request cancellation and dedup. A 401 from /auth/me is "anonymous", not an
  // error, so it resolves to null instead of putting the query in error state.
  const { data: user = null, isLoading } = useQuery({
    queryKey: queryKeys.auth.me,
    queryFn: async (): Promise<UserResponse | null> => {
      try {
        return await authApi.fetchCurrentUser();
      } catch {
        return null;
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
    <AuthContext.Provider value={{ user, isLoading, login, logout }}>
      {children}
    </AuthContext.Provider>
  );
}
