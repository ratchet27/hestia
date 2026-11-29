# Frontend Agent Guidelines

React 19 SPA in TypeScript, built with Vite. Bun is the package manager and script runner:
`bun install`, `bun run <script>`, `bunx <pkg>`, never npm/yarn/pnpm/npx. Tests run on Vitest
(`bun run test:run`), not Bun's own test runner.

## Code Quality (REQUIRED)

Run both before claiming any work is complete:

```bash
bun run check:write  # biome check --write src (format + safe lint fixes) && tsc --noEmit && knip
bun run test:run     # vitest run
```

CI runs the same (`bun run check` in Frontend Code Quality, `bun run test:run` in Frontend CI), so
every rule below is a CI gate. Iterate with `check:write`, which fixes and type-checks in one
pass; plain `bun run check` is verify-only, for confirming CI parity.

Style: explicit types on function signatures, no `any` without a reason, functional components
and hooks.

### Enforced rules

- **Generated API functions** (`src/api/generated/<tag>/*`) are imported only in `src/api/queries/**`;
  types from `src/api/generated/models` are fine everywhere. (`src/test/architecture.test.ts`)
- **No cross-feature imports**: `src/features/<x>/**` must not import `src/features/<y>/**`; shared
  code goes to `src/lib/` or `src/components/`. The one listed exception is `CreateProductModal`
  (stock) → `ProductForm` (products). (`src/test/architecture.test.ts`)
- **`src/components/**` and `src/lib/**` do not import `src/features/**`.** (`src/test/architecture.test.ts`)
- **Forms and buttons use the UI primitives** (see below): no raw `<select>`, `<textarea>`,
  `<input>` or `<button>` outside `src/components/ui/` and the allow-lists, no hand-written
  label/error classes. (`src/test/architecture.test.ts`; an allow-list entry fails once its file
  has no raw control left.)
- **Form limits match the backend.** Forms repeat the backend's maxima (`EXPIRY_DAYS_MAX`,
  `ADD_STOCK_QUANTITY_MAX`, …) and option lists; `src/test/apiLimits.test.ts` compares them with
  `backend/openapi.json`. App code never imports the spec.
- **`en.json` and `ru.json` have the same keys** (plural suffixes `_one/_few/_many/_other`
  ignored). (`src/i18n/locales.test.ts`)
- **No unused locals or parameters** (`tsc`), **no unused files, exports or dependencies**
  (`knip`, config `knip.json`): un-export or delete what it reports.

## Routes, navigation and adding a page

- `src/paths.ts` holds every route path (`paths.stock`, `paths.login`, …) and imports nothing, so
  pages, `api/client.ts` and the auth guard can use it. Navigate with these
  (`navigate(paths.tasks)`, `<Link to={paths.home}>`), never a string literal.
- `src/routes.tsx` holds `sections`, the signed-in pages in navigation order (`path`, `labelKey`,
  `icon`, `page`). `App.tsx` renders a `<Route>` per section inside `ProtectedRoute` + `Layout`,
  and `Navigation` a link per section. An unknown URL renders `NotFoundPage` inside the layout,
  so an anonymous visitor still goes to `/login`.
- Two modules because `routes.tsx` imports the pages and pages need paths: one file would be an
  import cycle.

**A new page touches:** `src/paths.ts`, `src/routes.tsx` (one `sections` entry),
`src/components/Icons.tsx` (only for a new nav icon), `en.json` + `ru.json` (`nav.<x>` and the
page's strings), `src/api/queries/keys.ts` + `src/api/queries/<resource>.ts` (hooks), a default GET
handler in `src/test/mocks/handlers.ts` if the page fetches on mount, and the new
`src/features/<x>/` folder. Import query modules directly; there is no barrel.

## Auth (`src/auth/`)

- `context.tsx`: `AuthProvider`, which owns the session query (`/auth/me`) plus `login`/`logout`;
  `hooks.ts`: `useAuth()`; `ProtectedRoute.tsx`: the route guard.
- Only a 401 from `/auth/me` means "anonymous". Any other failure (5xx, network) is `isError`, and
  `ProtectedRoute` shows a translated "could not reach the server" screen with a retry button, not
  the login page. The session query opts out of the global toast (`handlesError`).
- Auth is a same-origin session cookie (`SameSite=Lax`). In dev the SPA is on
  `http://localhost:5173` and the API on `https://localhost`, which are different sites, so
  `vite.config.ts` proxies `/api` and `src/api/client.ts` uses relative URLs. Leave
  `VITE_API_BASE_URL` empty: the backend has no CORS. Don't "fix" the dev split by loosening the
  cookie to `SameSite=None`. In prod the build is served by Caddy from the backend's origin
  (`docs/deployment.md`).

## UI primitives (`src/components/ui/`)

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
| Cancel/submit(/delete) row of a form | `FormActions` |

- `Field` gives the control its `id`, `aria-invalid` and `aria-describedby`; don't set them by hand
  or render your own error `<p>`. Pass RHF's `errors.x?.message` as `error`.
- `className` on primitives is for layout only (`flex-1`, `w-full`, grid placement). There is no
  class-conflict merging, so don't restyle with colours, borders or padding; add a variant.
- Colours come from the semantic tokens in `src/index.css` (`@theme`): `brand`, `brand-strong`,
  `surface`, `surface-muted`, `line`, `line-subtle`, `ink`, `ink-soft`, `ink-muted`, `danger*`,
  `success*` (e.g. `bg-brand`, `text-ink-muted`). Prefer them over raw palette shades in new code.
- A button that is not a button style (row, tab, toggle, card-shaped, dropdown option) is listed
  with a reason in `ALLOWED_RAW_BUTTONS` in `src/test/architecture.test.ts`; the dark login form
  is the only listed raw-input file.

## Loading and error states

A section backed by a query renders through `QueryState` (`src/components/QueryState.tsx`):
`<QueryState isLoading isError loading? errorMessage?>children</QueryState>` shows "Loading..."
(or the `loading` skeleton), then an error box (`errorMessage`, default `common.loadFailed`), then
`children`. Opt its queries out of the global toast with `{ handlesError: true }`; the box is then
the one reaction. A query whose failure only needs the toast (a secondary list feeding a dropdown)
needs none of this. Dashboard stat tiles show a pulsing placeholder while loading and "–" on
failure, never a 0.

## API client

`src/api/generated/**` is generated by Orval from the committed `backend/openapi.json`; never edit
it by hand. After the spec changes (`make openapi` in `backend/`, see `backend/AGENTS.md`
"OpenAPI"), run `bun run generate-api` (no backend needed) and commit the result with the spec.
Frontend Code Quality CI regenerates and fails on any difference.

The generated client and all manual calls go through the `apiFetch` mutator
(`src/api/client.ts`), which **wraps every response as `{ data: <parsedBody>, status, headers }`**.
For the standard `{ data: X }` envelope the value is therefore at **`result.data.data`**; get the
depth wrong and you silently bind the wrong object.

- `apiFetch` sends `credentials: "include"` and the `X-CSRF-Token` header from the `XSRF-TOKEN`
  cookie. No token lives in JS. On an unexpected `401` (not `/auth/me` or `/auth/login`) it
  hard-redirects to `/login`.
- **Hooks in `src/api/queries/` call the generated functions only** (no hand-written
  `apiFetch<Envelope>(url)`) and return `unwrap(await generatedCall())`. `unwrap`
  (`src/api/queries/unwrap.ts`) strips the double envelope and narrows the success|error union;
  `apiFetch` already threw for non-2xx, so no `if (status === 201)` guards.
- Query keys come from `src/api/queries/keys.ts`; every key extends its resource's `all` root, so
  `invalidateQueries({ queryKey: x.all })` covers the whole resource.
- Dates: `formatShortDate` in `src/lib/dates.ts`, never a hand-rolled `toLocaleDateString(…)`.
- Units: a product's `unit` is a backend `ProductUnit` code (`piece`, `kg`, …). Show it only through
  `formatUnit(t, unit, quantity?)` / `entryQuantity(t, unit)` in `src/lib/quantity.ts` (`units.<code>`),
  never the raw code. The product form's options are `Object.values(ProductUnit)` labelled
  `products.form.units.<code>`.
- **The server owns "today".** Day counts come from the API in household days
  (`days_until_expiry`, `days_until_due`; the household is UTC+5, the browser may be anywhere):
  overdue is `< 0`, due today is `0`. Never compute days from `Date` in the SPA.

## Errors (one reaction per failed request)

- `apiFetch` throws `ApiError` for every non-2xx: `status`, `type` (the backend's SCREAMING_SNAKE
  code), `detail`, `errors` (VALIDATION_ERROR's `[{property, violation}]`) and `problem`, the whole
  typed `ApiProblem` body. Match on `type`, never on `title`/`detail` text.
- **User-facing text is translated, never the backend's English.** `errorMessage(error)` in
  `src/api/errors.ts` maps `type` → `errors.<TYPE>` (both locales; interpolate the problem's
  snake_case fields, e.g. `{{product_name}}`, `{{usage_count}}`) and falls back to
  `errors.generic`. A new backend `type` the user can hit gets an `errors.<TYPE>` entry.
- **The global handler** (`createQueryClient()` in `src/api/queryClient.ts`) is the default
  reaction: `reportError` → one translated toast for every failed query and mutation, except a 401
  (`apiFetch` already redirected).
- **Opting out is explicit and per call site:** pass `{ handlesError: true }` to the hook
  (`useCreateProduct({ handlesError: true })`). The caller then owns the one reaction: an error
  state, field errors, or `reportError(error)` for whatever it does not handle; a 422 that a form
  cannot place on a field still gets `reportError`. Plain calls outside TanStack (`login`,
  `lookupBarcode`) have no global handler, so their callers react themselves.
- **Calling mutations:** from an event handler, `mutation.mutate(vars, { onSuccess })`; never await
  or catch it: a failure is reported globally and `onSuccess` does not run. `mutateAsync` only as a
  callback handed to a child that awaits it inside `try/catch` (ProductForm's `onSubmit`,
  ManagedList's `onAdd`); its catch either reports (the hook opted out) or deliberately does nothing
  (already reported). A bare `await mutateAsync(...)` with no catch is an unhandled rejection.

## Testing

Vitest + MSW + Testing Library. Tests sit next to the code (`Foo.tsx` / `Foo.test.tsx`).
Non-obvious infra in `src/test/`:

- **`setup.ts` makes `console.error` throw**: any unexpected console error (React act warnings,
  state after unmount) fails the test.
- **MSW runs with `onUnhandledRequest: "error"`**: every endpoint a component touches needs a
  handler. Defaults live in `mocks/handlers.ts` (including `GET /auth/me → 401`); override per test
  with `server.use(...)`. Mock errors with `problem(status, type, extra)` from `@/test/mocks/problem`.
- **`render` from `@/test/utils`** already wraps the providers (i18n, the production
  `createQueryClient`, `AuthProvider`, Router, `Toaster`), so toasts and opt-outs behave as in the
  app. Render the component directly; don't re-wrap.
- Tests run in **Russian**; assert on the RU strings.
- A test that depends on the browser's clock pins only `Date`:
  `vi.useFakeTimers({ toFake: ["Date"] })` + `vi.setSystemTime(...)`, which keeps
  `waitFor`/`userEvent` timers real.
