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

// Files that may keep a raw `<button>`. Everything else uses `Button` from
// src/components/ui. An entry fails the test once its file has no raw button
// left, so migrating a file also removes its line here.
const FOLLOW_UP = "migrated in a follow-up";
const ALLOWED_RAW_BUTTONS: Readonly<Record<string, string>> = {
  "components/LanguageSwitcher.tsx": "segmented toggle (aria-pressed)",
  "components/UserProfile.tsx": "text button on the dark sidebar",
  "features/products/ProductForm.tsx": "section disclosure toggle",
  "features/products/ProductsPage.tsx": "card-shaped product tiles",
  "features/settings/ManagedList.tsx": "list row: click the name to rename",
  "features/shopping/components/ProductSearchInput.tsx": "dropdown option rows",
  "features/shopping/components/ShoppingListItem.tsx":
    "round tick box that marks an item bought",
  "features/stock/components/AttentionCard.tsx":
    "compact pastel done/throw actions, no matching Button variant",
  "features/stock/components/AttentionSection.tsx": "show-all/collapse toggle",
  "features/stock/components/LocationTabs.tsx": "tabs",
  "features/stock/components/StockRow.tsx":
    "square consume tick in a table row",
  "features/dashboard/DashboardPage.tsx": FOLLOW_UP,
  "features/tasks/TasksPage.tsx": FOLLOW_UP,
  "features/tasks/components/ChoreCard.tsx": FOLLOW_UP,
  "features/tasks/components/TaskCard.tsx": FOLLOW_UP,
};

// Files that may keep raw `<input>` and the hand-written label/error classes:
// the login form sits on a dark surface, which Field/Input do not style.
const ALLOWED_RAW_INPUTS: Readonly<Record<string, string>> = {
  "features/auth/LoginPage.tsx": "dark-surface login form",
};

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

// UI primitives: forms and buttons are built from src/components/ui, so a
// restyle is one edit and Field's id/aria wiring cannot be forgotten.
const uiSources = sourceFiles(SRC)
  .map((full) => ({
    file: path.relative(SRC, full).split(path.sep).join("/"),
    code: readFileSync(full, "utf8"),
  }))
  .filter(
    ({ file }) =>
      file.endsWith(".tsx") &&
      !file.endsWith(".test.tsx") &&
      !file.startsWith("components/ui/"),
  );

const filesMatching = (
  pattern: RegExp,
  skip: (file: string) => boolean = () => false,
): string[] =>
  uiSources
    .filter(({ file, code }) => !skip(file) && pattern.test(code))
    .map(({ file }) => file);

describe("UI primitives", () => {
  it("finds the sources to check", () => {
    expect(uiSources.length).toBeGreaterThan(25);
  });

  it("uses Select and Textarea instead of raw <select>/<textarea>", () => {
    expect(filesMatching(/<(select|textarea)\b/)).toEqual([]);
  });

  it("uses Input, SearchInput or Checkbox instead of raw <input>", () => {
    expect(filesMatching(/<input\b/, (f) => f in ALLOWED_RAW_INPUTS)).toEqual(
      [],
    );
  });

  it("uses Button instead of raw <button>, except where listed", () => {
    expect(filesMatching(/<button\b/, (f) => f in ALLOWED_RAW_BUTTONS)).toEqual(
      [],
    );
  });

  it("lists only files that still have a raw <button> or <input>", () => {
    const withButton = filesMatching(/<button\b/);
    const withInput = filesMatching(/<input\b/);
    expect(
      Object.keys(ALLOWED_RAW_BUTTONS).filter((f) => !withButton.includes(f)),
    ).toEqual([]);
    expect(
      Object.keys(ALLOWED_RAW_INPUTS).filter((f) => !withInput.includes(f)),
    ).toEqual([]);
  });

  it("gets label and error text from Field, not hand-written classes", () => {
    expect(
      filesMatching(
        /block text-sm font-medium text-stone-|text-sm text-red-|text-red-\d+ text-sm/,
        (f) => f in ALLOWED_RAW_INPUTS,
      ),
    ).toEqual([]);
  });
});
