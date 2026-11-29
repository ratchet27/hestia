import { afterEach, describe, expect, it } from "vitest";
import i18n from "../i18n";
import { formatShortDate } from "./dates";

describe("formatShortDate", () => {
  afterEach(() => i18n.changeLanguage("ru"));

  it("formats a date-only string in Russian", () => {
    expect(formatShortDate("2025-01-15")).toMatch(/15 янв/i);
    expect(formatShortDate("2025-12-31")).toMatch(/31 дек/i);
  });

  it("follows the active language", async () => {
    await i18n.changeLanguage("en");
    expect(formatShortDate("2025-01-15")).toMatch(/Jan 15/);
  });

  it("renders a dash for a missing date", () => {
    expect(formatShortDate(null)).toBe("—");
  });
});
