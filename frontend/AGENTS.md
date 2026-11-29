# Frontend Agent Guidelines

## Stack

- React SPA
- Bun (package manager and script runner)
- Vite (dev server, build)
- TypeScript

## Bun Commands

- `bun install` instead of npm/yarn/pnpm install
- `bun run <script>` instead of npm run
- `bunx <pkg>` instead of npx
- `bun run test:run` for tests (uses vitest, NOT bun's native test runner)

## Code Quality (REQUIRED)

**You MUST run BOTH before claiming any work is complete:**

```bash
bun run check:write  # biome check --write src (auto-fixes format + safe lint) && tsc --noEmit && knip
bun run test:run     # vitest run — all tests must pass
```

CI runs the same two (`bun run check` in Frontend Code Quality, `bun run test:run` in Frontend CI),
so every rule below is a CI gate.

`check:write` is the working gate: it fixes formatting/imports/safe-lint **and** type-checks in
one pass (the frontend analogue of backend `make lint`, which also auto-fixes). Don't run a
verify-only check and then format separately — that's two passes for one job. Plain `bun run check`
(no `:write`) is the verify-only, CI-parity command; use it to confirm a clean tree, not to iterate.

Optionally use the `frontend-lint` skill, if available, for the full lint workflow.

Linting strictness: **5/10** (balanced)

- Enforce consistent formatting and imports
- Require explicit types for function signatures
- Allow reasonable type inference for variables
- No unused variables or imports
- No `any` without justification
- Prefer functional components and hooks

### Enforced rules

- **Generated API functions** (`src/api/generated/<tag>/*`) are imported only in `src/api/queries/**`;
  types from `src/api/generated/models` are fine everywhere. Enforced by `src/test/architecture.test.ts` (Vitest).
- **No cross-feature imports**: `src/features/<x>/**` must not import `src/features/<y>/**`. Shared code
  goes to `src/lib/` or `src/components/`. Enforced by `src/test/architecture.test.ts`; its one listed
  exception is `CreateProductModal` (stock) → `ProductForm` (products).
- **`src/components/**` and `src/lib/**` do not import `src/features/**`.** Enforced by `src/test/architecture.test.ts`.
- **`en.json` and `ru.json` have the same keys** (plural suffixes `_one/_few/_many/_other` ignored).
  Enforced by `src/i18n/locales.test.ts` (Vitest).
- **Forms and buttons use the UI primitives**: no raw `<select>`, `<textarea>` or `<input>`, no raw
  `<button>` outside the `ALLOWED_RAW_BUTTONS` list (tabs, toggles, rows, card-shaped buttons), and
  no hand-written label/error classes (`block text-sm font-medium text-stone-…`, `text-sm text-red-…`)
  outside `src/components/ui/`. Enforced by `src/test/architecture.test.ts`; an allow-list entry
  fails once its file has no raw control left.
- **No unused locals or parameters.** Enforced by `tsc` (`noUnusedLocals`, `noUnusedParameters`).
- **No unused files, exports or dependencies.** Enforced by `knip` (`bun run knip`, part of `check`;
  config `knip.json`, which ignores the generated client). Un-export or delete what it reports.

## Routes, navigation and adding a page

- `src/paths.ts` holds every route path (`paths.stock`, `paths.login`, …). It imports nothing, so
  pages, `api/client.ts` and the auth guard can use it. Navigate with these
  (`navigate(paths.tasks)`, `<Link to={paths.home}>`), never a string literal.
- `src/routes.tsx` holds `sections`, the signed-in app's pages in navigation order
  (`path`, `labelKey`, `icon`, `page`). `App.tsx` renders a `<Route>` per section inside the
  `ProtectedRoute` + `Layout`, and `Navigation` renders a link per section. An unknown URL
  renders `NotFoundPage` (inside the layout, so an anonymous visitor still goes to `/login`).
- Why two modules: `routes.tsx` imports the pages, and pages need paths, so one file would be an
  import cycle.

**A new page touches:** `src/paths.ts` (path), `src/routes.tsx` (one `sections` entry),
`src/components/Icons.tsx` (only if it needs a new nav icon), `en.json` + `ru.json` (`nav.<x>` and
the page's strings), `src/api/queries/keys.ts` + `src/api/queries/<resource>.ts` (hooks), a default
GET handler in `src/test/mocks/handlers.ts` if the page fetches on mount, and the new
`src/features/<x>/` folder. Import query modules directly (`api/queries/<resource>`); there is no
barrel.

## Auth (`src/auth/`)

- `context.tsx`: `AuthProvider`, which owns the session query (`/auth/me`) plus `login`/`logout`;
  `hooks.ts`: `useAuth()`; `ProtectedRoute.tsx`: the route guard.
- Only a 401 from `/auth/me` means "anonymous". Any other failure (5xx, network) is `isError`,
  and `ProtectedRoute` shows a translated "could not reach the server" screen with a retry button,
  not the login page. The session query opts out of the global toast (`handlesError`); that
  screen is its one reaction.

## Loading and error states

A section backed by a query renders through `QueryState` (`src/components/QueryState.tsx`):
`<QueryState isLoading isError loading? errorMessage?>children</QueryState>` shows "Loading..."
(or the `loading` skeleton), then an error box (`errorMessage`, default `common.loadFailed`), then
`children`. Opt its queries out of the global toast with `{ handlesError: true }`; the box is then
the one reaction. Used by DashboardPage (per panel), TasksPage and ProductsPage. A query whose
failure only needs the toast (a secondary list feeding a dropdown) needs none of this. The
dashboard's stat tiles show a pulsing placeholder while loading and "–" on failure, never a 0.

## UI primitives (`src/components/ui/`)

Forms and buttons are built from these, not from hand-written Tailwind strings:

| Need | Use |
|------|-----|
| Labelled form field (label, error, hint) | `<Field label error? hint? id?>` wrapping one control |
| Text/number/date input | `<Input {...register("x")} />` |
| Dropdown | `<Select>` with `<option>` children |
| Compact control (inline rename, ingredient rows) | `<Input size="sm">` / `<Select size="sm">`; replaces the native `size` attribute |
| Multi-line text | `<Textarea>` |
| Checkbox with its label beside it | `<Checkbox label {...register("x")} />` (own id; not wrapped in `Field`) |
| Search box with a magnifier | `<SearchInput>`; `className` goes on the wrapper, so give a fixed width by wrapping it |
| Any button | `<Button variant? size?>`: `primary` (default), `secondary`, `dark`, `success`, `danger`, `danger-outline`, `link`, `ghost` (boxless grey icon/✕ remove, red on hover); sizes `md` (default), `sm` (ignored by `link`/`ghost`). Defaults to `type="button"`; pass `type="submit"` explicitly |
| White bordered panel | `<Card className="p-5">` |
| Cancel/submit(/delete) row of a form | `FormActions` (already uses `Button`) |

- `Field` gives the control its `id`, `aria-invalid` and `aria-describedby`; don't set them by hand
  and don't render your own error `<p>`. Pass RHF's `errors.x?.message` as `error`.
- `className` on primitives is for layout only (`flex-1`, `w-full`, grid placement). There is no
  class-conflict merging, so don't pass colours, borders or padding to restyle them; add a variant.
- Colours come from the semantic tokens in `src/index.css` (`@theme`): `brand`, `brand-strong`,
  `surface`, `surface-muted`, `line`, `line-subtle`, `ink`, `ink-soft`, `ink-muted`, `danger*`,
  `success*` (e.g. `bg-brand`, `text-ink-muted`). Prefer them over raw palette shades in new code.
- Raw `<input>/<select>/<textarea>/<button>` with hand-written control classes belong only in
  `src/components/ui/`. The one exception is a button that is not a button style (row, tab,
  toggle, card-shaped, dropdown option), which is listed with a reason in `ALLOWED_RAW_BUTTONS`
  in `src/test/architecture.test.ts`; the dark login form is the only listed raw-input file.

## API Client Generation (Orval)

`src/api/generated/**` is generated from the committed spec `backend/openapi.json`;
never edit it by hand. After the spec changes (`make openapi` in `backend/`, see
`backend/AGENTS.md` "OpenAPI"):

```bash
bun run generate-api    # no backend needed; wipes and rewrites src/api/generated
```

Commit the result with the spec. Frontend Code Quality CI regenerates and fails on any
difference. `API_SPEC_URL=<url-or-path> bun run generate-api` overrides the input (e.g. a dev
backend's `https://localhost/api/doc.json`, which also needs `NODE_TLS_REJECT_UNAUTHORIZED=0`
for the self-signed certificate), but commit only output generated from `backend/openapi.json`.

Every error body is a generated `ApiProblem` (`application/problem+json`, 401/403/429 included).

## Errors (one reaction per failed request)

- `apiFetch` throws `ApiError` for every non-2xx: `status`, `type` (the backend's SCREAMING_SNAKE
  code), `detail`, `errors` (VALIDATION_ERROR's `[{property, violation}]`) and `problem`, the whole
  typed body for the extra fields. Match on `type`, never on `title`/`detail` text.
- **User-facing text is translated, never the backend's English.** `errorMessage(error)` in
  `src/api/errors.ts` maps `type` → `errors.<TYPE>` (both locales; interpolate the problem's
  snake_case fields, e.g. `{{product_name}}`, `{{usage_count}}`, `{{available}}`) and falls back to
  `errors.generic`. A new backend `type` the user can hit gets an `errors.<TYPE>` entry.
- **The global handler** (`createQueryClient()` in `src/api/queryClient.ts`) is the default
  reaction: `reportError` → one translated toast, for every failed query and mutation. The only
  status it skips is 401: `apiFetch` already redirected to `/login`.
- **Opting out is explicit and per call site:** pass `{ handlesError: true }` to the hook
  (`useCreateProduct({ handlesError: true })`, `useTasks("active", { handlesError: true })`). The
  caller then owns the one reaction: an error state, field errors, or `reportError(error)` for
  whatever it does not handle. A 422 that a form cannot place on a field still gets
  `reportError`. Today: ProductForm/RecipeForm (field mapping), TasksPage/ProductsPage
  (error states), DashboardPage (per-panel error states), AuthProvider (session retry screen),
  CreateProductModal (field mapping). Plain calls outside TanStack (`login`, `lookupBarcode`)
  have no global handler, so they react themselves (LoginPage's inline message, ScanModal's
  BARCODE_NOT_FOUND → "create it").
- **Calling mutations:** from an event handler, `mutation.mutate(vars, { onSuccess })`, and
  never await or catch: a failure is reported by the global handler and `onSuccess`
  (close, toast) does not run. `mutateAsync` only as a callback handed to a child that awaits
  it inside `try/catch` (ProductForm's and RecipeForm's `onSubmit`, ManagedList's `onAdd`/`onRename`). Its
  catch either reports (the hook opted out) or deliberately does nothing (already reported). A
  bare `await mutateAsync(...)` with no catch is an unhandled rejection.
- Tests render with the production wiring (`render` from `@/test/utils` uses
  `createQueryClient`), so toasts and opt-outs behave as in the app. Mock errors with
  `problem(status, type, extra)` from `@/test/mocks/problem`.

## API Client Contract (`src/api/client.ts`)

The generated Orval client and all manual calls go through the `apiFetch` mutator, which
**wraps every response as `{ data: <parsedBody>, status, headers }`**. So for an endpoint whose
JSON body is `{ data: X }` (the standard envelope), the value is at **`result.data.data`** — a
double unwrap. Get this depth wrong and you silently bind the wrong object.

- `apiFetch` sends `credentials: "include"` and attaches the `X-CSRF-Token` header from the
  `XSRF-TOKEN` cookie (`getCsrfToken`). Auth is a session cookie (no token in JS).
- On an unexpected `401` (not `/auth/me` or `/auth/login`) it hard-redirects to `/login`.
- **Hooks in `src/api/queries/` call the generated functions only** (no hand-written
  `apiFetch<Envelope>(url)` calls) and return `unwrap(await generatedCall())`. `unwrap`
  (`src/api/queries/unwrap.ts`) strips the double envelope and narrows the generated
  success|error union; `apiFetch` already threw for non-2xx, so no `if (status === 201)` guards.
- Query keys come from `src/api/queries/keys.ts`; every key extends its resource's `all` root,
  so `invalidateQueries({ queryKey: x.all })` always covers the whole resource.
- Dates: `src/lib/dates.ts` (locale-aware `formatShortDate`). Do not hand-roll
  `toLocaleDateString("ru-RU", …)`.
- Units: a product's `unit` is a backend `ProductUnit` code (`piece`, `kg`, …). Show it only through
  `formatUnit(t, unit, quantity?)` / `entryQuantity(t, unit)` in `src/lib/quantity.ts` (translated
  short form, `units.<code>`); never render the code. The product form's options are
  `Object.values(ProductUnit)` labelled `products.form.units.<code>`.
- **The server owns "today".** Day counts come from the API in household days
  (`days_until_expiry`, `days_until_due`; the household is UTC+5, the browser may be anywhere):
  overdue is `< 0`, due today is `0`. Never compute days from `Date` in the SPA.
- Tests that still depend on the browser's clock pin it: `vi.useFakeTimers({ toFake: ["Date"] })` +
  `vi.setSystemTime(...)`. Faking only `Date` keeps `waitFor`/`userEvent` timers real.

## Auth & dev server

Auth is a same-origin session cookie (`SameSite=Lax`). In dev the frontend is `http://localhost:5173`
and the API is `https://localhost` — **different "sites" under schemeful same-site**, which drops the
cookie. `vite.config.ts` proxies `/api` → `https://localhost` so the browser sees one origin, and
`src/api/client.ts` uses relative URLs, so no `.env` is needed (`VITE_API_BASE_URL`, typed in
`src/vite-env.d.ts`, stays empty: the backend has no CORS, so a different-origin API cannot work). In prod the build is baked into the backend image and served by Caddy from the same origin
(`docs/deployment.md`). Don't "fix" the dev split by loosening the cookie to `SameSite=None`.

## Testing

Vitest + MSW + Testing Library. Non-obvious infra (in `src/test/`):

- **`setup.ts` makes `console.error` throw** — any unexpected console error (incl. React act
  warnings, state-after-unmount) fails the test. Write effects/guards accordingly.
- **MSW runs with `onUnhandledRequest: "error"`** — every endpoint a component touches needs a
  handler. Default handlers live in `mocks/handlers.ts` (incl. a default `GET /auth/me → 401`);
  override per-test with `server.use(...)`.
- **`render` from `@/test/utils`** already wraps the app providers (i18n, QueryClient,
  `AuthProvider`, Router, react-hot-toast `Toaster`) — render the component directly, don't re-wrap.
- App default language is **Russian** (`react-i18next`); assert on the RU strings tests expect.
  `<html lang>` follows the active language (set in `src/i18n/index.ts`).
- Tests sit next to the code they test (`Foo.tsx` / `Foo.test.tsx`), also under `features/*/components/`.
