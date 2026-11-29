import i18n from "../i18n";

const DATE_ONLY = /^\d{4}-\d{2}-\d{2}$/;

// The API sends either a date-only string ("2025-01-15": best_before, due_date,
// next_due_date) or an ISO datetime (created_at). Date-only strings are parsed as
// LOCAL midnight; `new Date("2025-01-15")` would treat them as UTC and shift the
// day in any timezone west of Greenwich.
//
// Day counts ("in 3 days", overdue) come from the API in household days
// (days_until_expiry, days_until_due); never compute them here.
function parse(dateStr: string): Date {
  if (DATE_ONLY.test(dateStr)) {
    const [year, month, day] = dateStr.split("-").map(Number) as [
      number,
      number,
      number,
    ];
    return new Date(year, month - 1, day);
  }
  return new Date(dateStr);
}

/** "15 янв." / "Jan 15" in the active UI language. */
export function formatShortDate(dateStr: string | null): string {
  if (!dateStr) return "—";
  return parse(dateStr).toLocaleDateString(i18n.resolvedLanguage ?? "ru", {
    day: "numeric",
    month: "short",
  });
}
