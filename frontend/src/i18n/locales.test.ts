import { describe, expect, it } from "vitest";
import en from "./locales/en.json";
import ru from "./locales/ru.json";

// en and ru must define the same keys. Plural forms differ per language
// (en: _one/_other, ru: _one/_few/_many/_other), so the suffix is dropped
// before comparing.
const PLURAL_SUFFIX = /_(one|few|many|other)$/;

function baseKeys(tree: object, prefix = ""): Set<string> {
  const keys = new Set<string>();
  for (const [key, value] of Object.entries(tree)) {
    const full = prefix ? `${prefix}.${key}` : key;
    if (value !== null && typeof value === "object") {
      for (const nested of baseKeys(value, full)) keys.add(nested);
    } else {
      keys.add(full.replace(PLURAL_SUFFIX, ""));
    }
  }
  return keys;
}

describe("locale parity", () => {
  it("en and ru define the same keys", () => {
    const enKeys = baseKeys(en);
    const ruKeys = baseKeys(ru);

    expect({
      missingInRu: [...enKeys].filter((k) => !ruKeys.has(k)).sort(),
      missingInEn: [...ruKeys].filter((k) => !enKeys.has(k)).sort(),
    }).toEqual({ missingInRu: [], missingInEn: [] });
  });
});
