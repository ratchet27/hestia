import toast from "react-hot-toast";
import i18n from "../i18n";
import { ApiError } from "./client";

// Problem fields that are not interpolation values.
const STANDARD_FIELDS = new Set(["title", "type", "code", "detail", "errors"]);

/**
 * The user-facing text for a failed request: `errors.<TYPE>` from the locales,
 * interpolated with the problem's extra fields (`product_name`, `usage_count`,
 * `available`, ...), else the generic message. Never the backend's English.
 */
export function errorMessage(error: unknown): string {
  if (error instanceof ApiError && error.type) {
    const key = `errors.${error.type}`;
    if (i18n.exists(key)) {
      const values = Object.fromEntries(
        Object.entries(error.problem).filter(([k]) => !STANDARD_FIELDS.has(k)),
      );
      return i18n.t(key, values);
    }
  }
  return i18n.t("errors.generic");
}

/** The one default reaction to a failed request: a translated toast. */
export function reportError(error: unknown): void {
  toast.error(errorMessage(error));
}
