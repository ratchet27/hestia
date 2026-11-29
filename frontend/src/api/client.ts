import { paths } from "../paths";
import type { ApiProblem, ApiProblemErrorsItem } from "./generated/models";

// Empty by default: the API is same-origin. In dev the Vite proxy forwards /api
// to the backend; in prod Caddy serves the SPA and the API from one host.
// VITE_API_BASE_URL stays empty: with no CORS a different origin cannot work.
const BASE_URL = import.meta.env.VITE_API_BASE_URL || "";

/**
 * A failed request. `problem` is the backend's RFC 7807 body (every error the
 * API sends is one; see backend/AGENTS.md "Errors"), empty when there was no
 * JSON body. Feature code matches on `type`, never on `title`/`detail`, which
 * are English and not shown to users (see `errorMessage` in ./errors).
 */
export class ApiError extends Error {
  readonly problem: Partial<ApiProblem>;

  constructor(
    readonly status: number,
    problem: Partial<ApiProblem> = {},
  ) {
    super(problem.title ?? `Request failed with ${status}`);
    this.name = "ApiError";
    this.problem = problem;
  }

  /** The backend's stable SCREAMING_SNAKE code, e.g. "PRODUCT_NOT_FOUND". */
  get type(): string | undefined {
    return this.problem.type;
  }

  get detail(): string | undefined {
    return this.problem.detail;
  }

  /** VALIDATION_ERROR's violations; `property` is the wire (snake_case) field name. */
  get errors(): ApiProblemErrorsItem[] {
    return this.problem.errors ?? [];
  }
}

// Reads the double-submit CSRF token set by the backend (XSRF-TOKEN cookie).
function getCsrfToken(): string | null {
  const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  return match ? decodeURIComponent(match[1]!) : null;
}

export async function apiFetch<T>(
  url: string,
  options?: RequestInit,
): Promise<T> {
  const reqHeaders: HeadersInit = {
    "Content-Type": "application/json",
    Accept: "application/json",
    ...options?.headers,
  };

  // Add CSRF token if available
  const csrfToken = getCsrfToken();
  if (csrfToken) {
    (reqHeaders as Record<string, string>)["X-CSRF-Token"] = csrfToken;
  }

  const response = await fetch(`${BASE_URL}${url}`, {
    ...options,
    headers: reqHeaders,
    credentials: "include", // Include cookies for session auth
  });

  // Handle 204 No Content
  if (response.status === 204) {
    return {
      data: undefined,
      status: response.status,
      headers: response.headers,
    } as T;
  }

  // Parse response body
  let data: unknown;
  try {
    data = await response.json();
  } catch {
    // Response body is not JSON
    if (!response.ok) {
      throw new ApiError(response.status);
    }
    return {
      data: undefined,
      status: response.status,
      headers: response.headers,
    } as T;
  }

  // Handle errors - throw so they don't reach calling code
  if (!response.ok) {
    if (
      response.status === 401 &&
      !url.includes("/auth/me") &&
      !url.includes("/auth/login") &&
      typeof window !== "undefined" &&
      window.location.pathname !== paths.login
    ) {
      window.location.assign(paths.login);
    }

    throw new ApiError(response.status, data as Partial<ApiProblem>);
  }

  // Wrap successful response as Orval expects: { data, status, headers }
  return {
    data,
    status: response.status,
    headers: response.headers,
  } as T;
}
