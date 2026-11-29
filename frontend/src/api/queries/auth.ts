import {
  getApiAuthCsrf,
  getApiAuthMe,
  postApiAuthLogin,
  postApiAuthLogout,
} from "../generated/auth/auth";
import type { UserResponse } from "../generated/models";
import { unwrap } from "./unwrap";

// Thin wrappers for `AuthProvider` (src/data/context.tsx), which owns the
// session query and decides how each failure is treated.

export async function fetchCurrentUser(): Promise<UserResponse> {
  return unwrap(await getApiAuthMe());
}

/** Primes the XSRF-TOKEN cookie that the login POST must echo. */
export async function fetchCsrfCookie(): Promise<void> {
  await getApiAuthCsrf();
}

export async function login(
  username: string,
  password: string,
): Promise<UserResponse> {
  return unwrap(await postApiAuthLogin({ username, password }));
}

export async function logout(): Promise<void> {
  await postApiAuthLogout();
}
