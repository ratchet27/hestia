# Design Decisions Log – Home ERP

This document records *why* the original Grocy-based plan was changed and how the current specification emerged.

It exists to keep the project coherent over time.

---

## 1. Initial state

The project started as a full Grocy rewrite based on deep analysis of:
- Grocy source code
- Grocy UI
- Grocy data model
- Grocy edge cases

The result was technically correct but too complex for real daily use.

---

## 2. Reality check

The system is for:
- one household
- two people
- daily use
- stress reduction

Not for:
- scale
- plugins
- public API users
- extensibility

This forced a shift from completeness to usability.

---

## 3. Key decisions

### 3.1 Stock-first, not meal-first

Inventory truth is harder and more valuable than meal planning.
Meals are built *from* stock, not the other way around.

---

### 3.2 Barcode-first input

Typing is friction.
Scanning is natural.
Local barcode DB is mandatory (Kazakhstan reality).

---

### 3.3 Simplified locations

Locations are logical buckets, not physical modeling.
Freezer logic was dropped intentionally.

---

### 3.4 Dropped tare/open/freezer logic

These features add complexity without improving daily life.
They were removed to keep the system usable.

---

### 3.5 Web app only

A native mobile app would increase maintenance burden.
Mobile web + Telegram is sufficient.

---

### 3.6 Telegram as awareness layer

Telegram is used for:
- reminders
- summaries
- notifications

Not for control or editing.

One shared household chat, not per-person messages: expiry concerns the whole
household. An empty daily summary is not sent, so a message always means
something needs using up.

---

### 3.7 Localization early

Russian is the daily language.
I18n added from day one to avoid painful refactors.

---

### 3.8 Authentication choice

Sessions for browser users.
API keys for bots.
No JWT for web.
No OAuth.

Accounts are created from the console (`app:user:create`); there is no sign-up
page, so no public attack surface. Everyone has the same rights and there is no
2FA: two equal adults do not need roles.

---

### 3.9 API boundary decision

All endpoints live under `/api/internal/v1`.
This makes future external APIs possible without refactors.

---

### 3.10 A recipe's shortfall beats the auto-added amount

A product has one shopping-list item. When "add missing" finds an auto-added
item smaller than the recipe's shortfall, it raises the amount and the item
becomes a recipe item.

Rejected: leaving the existing item untouched. The list then says "milk × 2"
when the recipe needs five, and the button has silently done nothing.

Trade-off accepted: a recipe item is owned by the household, not by the stock
level. It does not grow or shrink with stock and is not removed when the product
is restocked — it goes when someone ticks it off. Keeping it automatic would need
a second number on the item ("needed for a recipe"); not worth it until stuck
items actually annoy.

---

### 3.11 Behaviour settled during the 2026-11 consistency pass

Small rules that had no single definition before and now have one:

- The stock overview lists active products only. An archived product is not
  "low", even if some of it is still on the shelf.
- A product created with a minimum stock goes on the shopping list at once, not
  on its first stock change.
- A duplicate product name is a conflict (409), like a duplicate category or
  location, not a validation error.
- Saving a product replaces it: a unit left out becomes `piece`.
- Units are a closed set (`piece`, `kg`, `g`, `l`, `ml`, `pack`).
- Numbers have upper bounds: 50 units per "add stock", 10 000 for consumed
  quantities, shopping amounts and recipe counts, 100 000 for a minimum stock,
  3 650 days for expiry windows. The numbers are arbitrary; they exist so that a
  typo is an error, not a crash.
- A completed task stays visible for 72 hours.
- A chore's due day is a calendar day in the household's timezone, not an instant.
- Every login is remembered for seven days.

---

### 3.12 Stock is a count of rows

One stock entry per unit; consuming deletes rows, FIFO. No quantity column, no
movement log. The real operations are "order and limit" and "count", which SQL
does well, so there is no in-memory stock aggregate: it would load every entry
to consume one.

---

### 3.13 Recipes are built in, not integrated

What matters is fulfillment: can we cook this with what is on the shelf, what is
missing, and take it out of stock when cooked. An external recipe manager
(Mealie and the like) cannot see Hestia's stock, so integrating one would add a
service, a sync layer and fuzzy ingredient matching and still leave the whole
fulfillment engine to build. Recipe management beyond that (photos, servings,
meal plans, web import) stays out.

Stock cannot hold half a pack, so each ingredient says whether cooking consumes
it: chicken does, a pack of pasta that lasts many dinners does not (it is only
checked). A multi-pack marked as consumed is accepted imprecision, corrected
like any other stock mistake. Tracking opened or partial amounts was rejected.

---

### 3.14 Settings stay minimal

Settings hold only what differs per household: language, locations, categories,
and the Telegram status with a test message. A profile page (two known users),
in-app Telegram configuration and data export/import wait for a concrete need
(spec §19): backups are a database job (`pg_dump`), and Telegram is configured
in the environment, not in a settings table. No "clear all data": it is a
footgun. A category or location can be deleted only when nothing uses it; there
is no bulk reassignment.

---

### 3.15 Deliberately absent from the backend

These look like missing structure but are refused on purpose, because each adds
cost without protecting a real rule:

- No checked or business-versus-system exception hierarchy: one `ApiException`
  carrying an `ApiProblem`, one listener.
- No CQRS read models, no event sourcing.
- No value objects for simple invariants: request validation and database
  constraints already cover them; closed sets are native enums.

---

## 4. Hosting decisions

- Single-origin deployment: the SPA build is served alongside the Symfony API
  behind one origin (FrankenPHP/Caddy), so the `SameSite=Lax` session cookie is
  sent on API calls — see spec §4
- No CORS: dev (Vite proxy) and prod (one image) are single-origin, so
  `nelmio/cors-bundle` was removed (2026-11) rather than kept as unused config —
  see spec §4
- Multi-subdomain split (`ui.*` / `api.*`) with a parent-domain cookie, the
  original plan, is deferred to the roadmap — see spec §19
- Implemented 2026-09: the prod Docker image builds the SPA in a `bun` stage and
  copies `dist/` into `/app/public`; the Caddyfile rewrites non-file, non-`/api`
  paths to `index.html`. One deployable artifact (one version, one rollback), no
  CORS, strict CSP. Trade-off accepted: a frontend-only change rebuilds the image
  (about a minute, the `bun` stage is cached) and static assets come from the
  host, not a CDN; neither matters at household scale. See `docs/deployment.md`.
- Implemented 2026-11: Messenger's `async` queue moved from RabbitMQ to the
  Doctrine transport (a `messenger_messages` table in PostgreSQL, already used
  for `failed`). The broker carried one message a day, the web process never
  published to it yet waited for it at startup, and it cost a container, a PHP
  extension, a package and four settings. Trade-off accepted: the worker polls
  the table once a second instead of being pushed messages. See `docs/deployment.md`.

---

## 5. Guiding rule going forward

> If a feature makes daily use harder, it is wrong — even if it is architecturally beautiful.

This rule overrides all others.

