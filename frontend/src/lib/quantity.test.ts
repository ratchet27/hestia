import { afterEach, describe, expect, it } from "vitest";
import { ProductUnit } from "@/api/generated/models";
import i18n from "@/i18n";
import { entryQuantity, formatUnit } from "./quantity";

describe("formatUnit", () => {
  afterEach(() => i18n.changeLanguage("ru"));

  it("translates every unit in both languages, never echoing the code", () => {
    for (const lng of ["ru", "en"]) {
      const t = i18n.getFixedT(lng);
      for (const unit of Object.values(ProductUnit)) {
        expect(i18n.exists(`units.${unit}`, { lng }), `${lng} ${unit}`).toBe(
          true,
        );
        expect(formatUnit(t, unit)).not.toContain("units.");
      }
    }
  });

  it("shows the Russian short forms", () => {
    const t = i18n.getFixedT("ru");
    expect(Object.values(ProductUnit).map((u) => formatUnit(t, u))).toEqual([
      "шт",
      "кг",
      "г",
      "л",
      "мл",
      "уп",
    ]);
    expect(formatUnit(t, "piece", 3)).toBe("3 шт");
  });

  it("shows the English short forms, singular for one piece", () => {
    const t = i18n.getFixedT("en");
    expect(Object.values(ProductUnit).map((u) => formatUnit(t, u))).toEqual([
      "pcs",
      "kg",
      "g",
      "l",
      "ml",
      "pk",
    ]);
    expect(formatUnit(t, "piece", 1)).toBe("1 pc");
    expect(formatUnit(t, "piece", 2)).toBe("2 pcs");
    expect(formatUnit(t, "kg", 1)).toBe("1 kg");
  });

  it("entryQuantity is always one unit", () => {
    expect(entryQuantity(i18n.getFixedT("en"), "l")).toBe("1 l");
    expect(entryQuantity(i18n.getFixedT("ru"), "piece")).toBe("1 шт");
  });
});
