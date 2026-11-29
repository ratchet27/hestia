import { readdirSync, readFileSync } from "node:fs";
import path from "node:path";
import { describe, expect, it } from "vitest";

// Import boundaries, checked by scanning import specifiers. Biome's
// noRestrictedImports matches the raw specifier text, and this codebase mixes
// `@/…` with `../../…`, so a rule like "features/x must not import features/y"
// cannot be written as a glob. Here every specifier is resolved to a path
// under src/ first.

const SRC = path.resolve(__dirname, "..");

// One allowed cross-feature import. Stock's barcode flow creates a missing
// product in place, with the same form the products page uses. Moving
// ProductForm (and its barcodes helper) into src/components would make a
// generic-UI folder own a product-specific form, so the edge stays and is
// listed here. The test fails if this import disappears, so a fix removes the
// entry too.
const ALLOWED_CROSS_FEATURE: ReadonlyArray<{ from: string; to: string }> = [
  {
    from: "features/stock/components/CreateProductModal.tsx",
    to: "features/products/ProductForm",
  },
];

interface Import {
  file: string; // src-relative, e.g. "features/stock/StockPage.tsx"
  target: string; // src-relative resolved specifier, no extension added
}

function sourceFiles(dir: string): string[] {
  return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      return full === path.join(SRC, "api", "generated")
        ? []
        : sourceFiles(full);
    }
    return /\.tsx?$/.test(entry.name) ? [full] : [];
  });
}

const SPECIFIER =
  /(?:\bfrom\s+|\bimport\s+|\bimport\s*\(\s*|\bvi\.mock\(\s*)["']([^"']+)["']/g;

function collectImports(): Import[] {
  return sourceFiles(SRC).flatMap((full) => {
    const file = path.relative(SRC, full).split(path.sep).join("/");
    const code = readFileSync(full, "utf8");
    return [...code.matchAll(SPECIFIER)].flatMap(([, spec]) => {
      let resolved: string;
      if (spec?.startsWith("@/")) {
        resolved = path.join(SRC, spec.slice(2));
      } else if (spec?.startsWith(".")) {
        resolved = path.resolve(path.dirname(full), spec);
      } else {
        return []; // package import
      }
      const target = path.relative(SRC, resolved).split(path.sep).join("/");
      return [{ file, target }];
    });
  });
}

const featureOf = (p: string): string | undefined =>
  /^features\/([^/]+)\//.exec(p)?.[1];

const imports = collectImports();

describe("import boundaries", () => {
  it("finds imports to check", () => {
    expect(imports.length).toBeGreaterThan(100);
  });

  it("calls generated API functions only from src/api/queries", () => {
    const violations = imports
      .filter(({ target }) => /^api\/generated\/(?!models(\/|$))/.test(target))
      .filter(({ file }) => !file.startsWith("api/queries/"))
      .map(({ file, target }) => `${file} -> ${target}`);

    expect(violations).toEqual([]);
  });

  it("keeps features independent of each other", () => {
    const crossFeature = imports.filter(({ file, target }) => {
      const from = featureOf(file);
      const to = featureOf(target);
      return from !== undefined && to !== undefined && from !== to;
    });
    const isAllowed = (i: Import): boolean =>
      ALLOWED_CROSS_FEATURE.some((a) => a.from === i.file && a.to === i.target);

    expect(
      crossFeature
        .filter((i) => !isAllowed(i))
        .map(({ file, target }) => `${file} -> ${target}`),
    ).toEqual([]);
    expect(crossFeature.filter(isAllowed)).toHaveLength(
      ALLOWED_CROSS_FEATURE.length,
    );
  });

  it("keeps src/components and src/lib free of feature imports", () => {
    const violations = imports
      .filter(({ file }) => /^(components|lib)\//.test(file))
      .filter(({ target }) => target.startsWith("features/"))
      .map(({ file, target }) => `${file} -> ${target}`);

    expect(violations).toEqual([]);
  });
});
