import { HttpResponse } from "msw";

/** An RFC 7807 problem response, as the backend sends every error. */
export function problem(
  code: number,
  type: string,
  extra: Record<string, unknown> = {},
): Response {
  return HttpResponse.json(
    { title: type, type, code, ...extra },
    { status: code, headers: { "Content-Type": "application/problem+json" } },
  );
}
