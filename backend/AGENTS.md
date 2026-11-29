# Hestia Backend

Symfony 8.1 API backend running on FrankenPHP with PostgreSQL.

## Session Startup (REQUIRED)

**At the start of EVERY session, you MUST:**

1. Check if Docker containers are running: `docker compose ps`
2. If not running, start them: `make up` (or `docker compose up -d`)
3. If containers are stuck (e.g., database waiting indefinitely), restart:
   ```bash
   make down && make up
   ```
4. If port 5432 is in use by host PostgreSQL, ask user to stop it first

**Do NOT proceed with backend work until containers are healthy.**

## Tech Stack

- PHP 8.4+ with Symfony 8.1
- FrankenPHP (Caddy-based PHP server)
- PostgreSQL 18 (also holds the Messenger queues; there is no message broker)
- Docker Compose for development

## Development

```bash
# Start containers
docker compose up -d

# View logs
docker compose logs -f php

# Stop containers
docker compose down
```

Application runs at https://localhost (self-signed cert).

## Key Paths

```
src/
├── Controller/     # HTTP controllers
├── OpenApi/        # Response envelopes + OpenAPI attributes/describers
├── Entity/         # Doctrine entities
├── Repository/     # Doctrine repositories
└── Service/        # Business logic

config/
├── packages/       # Bundle configuration
├── routes.yaml     # Route definitions
└── services.yaml   # Service container config
```

## Conventions

### Controllers
- One controller per resource
- Use `#[Route]` attributes
- Return JSON responses via `JsonResponse` or serializer

#### Controller conventions

Route names become operationIds and therefore the generated frontend function names
(`api_products_list` → `getApiProductsList`), so keep one dialect:

- **Route name:** `api_<resource>_<action>`. `<resource>` is the path below `/api/internal/v1`
  without its `{params}`, `/` and `-` turned into `_` (`/stocks/entries/{uuid}` → `stocks_entries`,
  `/shopping-list/clear-completed` → `shopping_list_clear_completed`). Append a CRUD action
  (`list`, `show`, `create`, `update`, `delete`) for CRUD routes; a custom-action path
  (`/chores/{uuid}/done`, `/stocks/add`) already ends in its verb and gets nothing more.
- **Action methods:** `list` (collection GET), `show`, `create`, `update`, `delete`; custom actions
  are named for what they do (`markDone`, `cook`). A controller serving two resources suffixes the
  second one's methods (`StockController::showEntry`).
- **PUT vs PATCH:** a full update is `PUT` with the same `Save*Request` as `POST`. `PATCH` only when
  every field of the body is optional (a genuinely partial update: `UpdateShoppingItemRequest`,
  `UpdateStockEntryRequest`) or for a bodiless state flip (`PATCH /tasks/{uuid}/done`).
- **Query strings:** always a `#[MapQueryString]` DTO in `src/Request/*Query.php` with a default
  value, never `$request->query->get…()`. A closed set of values is a backed enum
  (`TaskListStatus`), so an unknown value is a 422 and the spec/client get the enum.

`ApiConventionsTest` checks the route-name scheme against the HTTP method and that no PATCH
body has a required field.

#### UUID Route Parameters

Use Symfony's `Uuid` type-hint with `Requirement::UUID_V7` for automatic validation:

```php
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[Route('/products/{uuid}', requirements: ['uuid' => Requirement::UUID_V7], methods: ['GET'])]
public function show(Uuid $uuid): JsonResponse
{
    // $uuid is already a Uuid object - no manual validation needed
}
```

**Do NOT** use raw regex patterns or manual `Uuid::fromString()` with try/catch.

Invalid UUIDs return 404 (route not matched) rather than 400.

#### OpenAPI

The spec is committed as `openapi.json` and the frontend client is generated from that
file, so the PHP attributes are the contract. CI fails when `openapi.json` is stale
(Backend CI) or when `frontend/src/api/generated` no longer matches it (Frontend Code Quality).
`OpenApiSpecTest` holds the spec to the rules below.

**After any change to a route, a request/response DTO or a response attribute:**

```bash
make openapi                                   # rewrites openapi.json (test env, no web server)
cd ../frontend && bun run generate-api         # regenerates src/api/generated from it
```

Commit both. `openapi.json` and `src/api/generated/**` are generator output: never edit them by hand.

**Success responses** use the envelope classes in `src/OpenApi/`. Each one is both the
attribute that documents the envelope and the `body()` that builds it, so the two cannot
drift. State the DTO class once:

```php
use App\OpenApi\DataResponse;
use App\OpenApi\ListResponse;
use App\OpenApi\ProblemResponse;

#[OA\Get(summary: 'Get product', description: 'Returns a single product by its UUID.')]
#[DataResponse(ProductResponse::class, 'Product details')]
#[ProblemResponse(Response::HTTP_NOT_FOUND, 'Product not found (PRODUCT_NOT_FOUND)')]
public function show(Uuid $uuid): JsonResponse
{
    return $this->json(DataResponse::body($this->mapper->map($product, ProductResponse::class)));
}
```

- `#[DataResponse(Dto::class, 'description')]` + `DataResponse::body($dto)` → `{ "data": <dto> }`.
  For a non-200 pass the status to both: `#[DataResponse(Dto::class, 'Created', Response::HTTP_CREATED)]`
  and `$this->json(DataResponse::body($dto), Response::HTTP_CREATED)`.
- `#[ListResponse(Dto::class, 'description')]` + `ListResponse::body($dtos)` → `{ "data": [...], "meta": { "total": n } }`.
- No body: `#[OA\Response(response: 204, description: '...')]`.
- Never write `['data' => ...]` or an inline `OA\JsonContent` envelope by hand, and never put
  a raw array under `data`: give it a response DTO (e.g. `AddStockResultResponse`).
- Arrays inside DTOs: document them as `list<Dto>`, not `Dto[]`. `Dto[]` means "any keys"
  and the spec then says "array or object keyed by index". Only use `list<>` when the value
  really is a list at runtime (see `ProductResponse::$barcodes` for one that is not).

**Errors.** Declare only the action's *own* failures, one `#[ProblemResponse(status, description)]`
per status, naming the problem `type`s in the description. Take the status from the exception
class the service actually throws (`src/Exception/**`), not from memory, and when one status
covers several types, list them all (`'Validation failed (VALIDATION_ERROR), or the location
does not exist (INVALID_LOCATION_REFERENCE)'`).

`PipelineProblemsDescriber` adds the failures every action inherits from the request
pipeline; do not declare these yourself unless the same status also has an action-specific cause:

| Status | Body | Added when |
|---|---|---|
| 401 | `ApiProblem` UNAUTHENTICATED | the path is not `PUBLIC_ACCESS` in `security.yaml` `access_control` |
| 403 | `ApiProblem` CSRF_TOKEN_INVALID | `CsrfDoubleSubmitSubscriber::protects()` (unsafe methods except login/logout) |
| 400 | `ApiProblem` BAD_REQUEST | the action has a `#[MapRequestPayload]` (malformed or empty JSON) |
| 422 | `ApiProblem` VALIDATION_ERROR | the action has a `#[MapRequestPayload]` or `#[MapQueryString]` |

If an action declares one of these statuses itself (e.g. a 422 that also covers
`INVALID_*_REFERENCE`), its own entry wins, so its description must mention the pipeline cause too.

The `ApiProblem` schema is written by hand in `config/packages/nelmio_api_doc.yaml`,
because `ApiProblem`'s PHP properties (`extraData`) are not its wire shape. Change it
together with `ApiProblem::jsonSerialize()`.

- Use `#[OA\Get]`, `#[OA\Post]`, `#[OA\Put]`, `#[OA\Patch]`, `#[OA\Delete]` with `summary` and `description`.
- Path parameters are auto-documented from the route, so no `#[OA\Parameter]` is needed for them.
- The `/api/doc` Swagger UI and `/api/doc.json` routes still exist in dev only, for browsing.
- `NelmioApiDocBundle` is registered for dev + test only, `TwigBundle` (a dev dependency, with
  `symfony/asset`) for dev only. Prod code may use the `OpenApi\Attributes` / Nelmio `Model`
  attribute classes (they stay in `require`), never a `nelmio_api_doc.*` or Twig service.

### Services
- Constructor injection (autowired)
- Interfaces for external dependencies
- Suffix with purpose: `UserService`, `TokenGenerator`

### Entities
- Doctrine ORM with attributes
- Repository pattern for queries
- UUID primary keys preferred
- No validation on entities (`Assert\*`, `#[UniqueEntity]`): input rules live on the Request DTOs only.
- Unique fields: `#[ORM\Column(unique: true)]` is the only check. Flush through
  `App\Service\UniqueConstraint::flushOr()` and turn the violation into a 409 `*_NAME_TAKEN` /
  `BARCODE_ALREADY_EXISTS` (race-safe, no pre-check). It must be the request's last write: a failed
  flush closes the EntityManager.

### Errors

Every error response, 4xx and 5xx, is an RFC 7807 `ApiProblem` sent as
`application/problem+json`: `title` (generic, English, for logs and humans reading the
wire), `type` (stable SCREAMING_SNAKE code the frontend translates and matches on),
`code` (HTTP status), optional `detail` (specifics for this occurrence, e.g. "only 2
available") and flat snake_case `extraData`. Domain errors are an `ApiException`
carrying one. Rules:

- `ApiProblem::toResponse()` is the only place a problem becomes a response:
  `ApiExceptionListener` and the security handlers (`JsonAuthenticationEntryPoint`,
  `AuthenticationFailureHandler`, `CsrfDoubleSubmitSubscriber`) all go through it.
- The status (`code`) is a required constructor argument; pick it with the rules below.
- "Not found" errors extend `EntityNotFoundException` and only supply title + type.
- Use `Response::HTTP_*` constants, never bare ints.
  - 404 = the resource addressed by the **URL** does not exist (`PRODUCT_NOT_FOUND` for
    `/products/{uuid}`).
  - 409 = the current state conflicts with a well-formed request (name taken, in use,
    insufficient stock, not cookable, product archived).
  - 422 = a reference in the **payload** does not resolve: `Exception\Reference\Invalid{Product,Category,Location}ReferenceException`
    (`INVALID_*_REFERENCE`), never the URL's `*_NOT_FOUND`. Validation failures are 422 too.
- `extraData` keys are snake_case (`usage_count`, `product_name`). `ApiTestTrait::assertErrorResponse`
  enforces it on every problem the functional suite asserts.
- Security problems: 401 `UNAUTHENTICATED` (no session), 401 `INVALID_CREDENTIALS` (bad
  login), 403 `CSRF_TOKEN_INVALID`, 429 `TOO_MANY_LOGIN_ATTEMPTS` (login throttling, with
  `retry_after_minutes`).
- Put per-occurrence text in `detail`, not in `extraData['message']`. The frontend shows
  neither `title` nor `detail` to users: it translates `type` (`errors.<TYPE>` in its locales),
  so a new `type` needs a translation there and the extra fields it interpolates.
- Validation failures (`VALIDATION_ERROR`, 422) list `errors: [{property, violation}]` with
  `property` in the **wire** (snake_case) name, not the DTO property; the frontend maps
  it straight onto form fields.
- Never echo `\Throwable::getMessage()` to the client (see `TelegramController::test`):
  map to a fixed code and let the logger keep the detail.
- Exception classes are `final`.

### DTO property names

`App\Request` and `App\Response` properties are **camelCase** in PHP (`$defaultExpiryDays`,
`$includeArchived`); the wire is snake_case (`default_expiry_days`). The serializer's
`camel_case_to_snake_case` name converter (`framework.serializer.name_converter`) translates
both ways: request payloads (`#[MapRequestPayload]`), query strings (`#[MapQueryString]`),
responses, the OpenAPI spec (nelmio) and the `property` of validation errors
(`ApiExceptionListener` uses the same converter service). `#[Map(source: Entity::class)]`
DTOs need camelCase anyway to match the entity's properties. Never write a snake_case
property, `#[SerializedName]`, or a hand-rolled case conversion;
`tests/Unit/Architecture/DtoPropertyNamingTest` fails on any public property with `_`.

### Response mapping

Turn entities into response DTOs using exactly one of these, by case:

1. **Flat entity → DTO, no computed fields:** Symfony ObjectMapper `#[Map]` on the
   DTO (e.g. `CategoryResponse`, `LocationResponse`, `ProductResponse`).
2. **Entity → DTO with computed/derived fields:** a pure static factory
   `DTO::fromEntity(Entity $e, …scalars): self` on the DTO (e.g.
   `StockEntryResponse`, `ExpiringEntryResponse`, `ShoppingItemResponse`, `TaskResponse`,
   `ChoreResponse`). Keep the factory free of services — if a value needs a collaborator (e.g.
   `days_until_expiry`/`days_until_due` need `HouseholdCalendar`), the **service** computes the
   scalar, passes it in and returns the DTO. This keeps factories unit-testable with no container.
3. **DTO assembled from queries / aggregates / multiple sources** (no single source
   entity): build it in the **service** (e.g. `ConsumeResultResponse`,
   `ProductSummaryResponse`). No `#[Map]`, no `fromEntity`.

**Who builds it** follows from the mechanism, so a reader can predict every signature:

- **Case 1 (`#[Map]`):** the service returns the entity; the controller maps it
  (`ProductService`, `BarcodeService` → `ProductResponse`).
- **Cases 2 and 3:** the service returns the response DTO, for every method of that resource,
  writes included (`addStock`, `updateEntry`, `ShoppingListService::addItem`, `CategoryService::create`).
  The controller passes it to the envelope and never calls `fromEntity` itself.
- A service never returns a mix for one resource, and a controller never fetches a second time to
  build a response.

**Never** build a response array inline in a controller — controllers return DTOs.
Constructing a nested DTO via its constructor inside a factory/service is composition,
not a fourth mechanism.

**Find or 404:** `$this->repository->find($id) ?? throw new XNotFoundException($id)` inline when a
service looks the entity up once; a private `getX(Uuid): X` with that one line when it does so more
than once. A public reader that returns the DTO is `show…` (`showEntry`, `showChore`, `RecipeService::show`).
The same `?? throw` form applies to payload references (`Invalid*ReferenceException`).

Date formatting: `DateTimeImmutable` fields serialize as ISO-8601/ATOM **in UTC** via
`DateTimeImmutableNormalizer`; date-only fields (e.g. `best_before`, `due_date`, `next_due_date`) are formatted
`Y-m-d` in the factory/service (so a DTO with one is never a plain `#[Map]`) and carry
`#[OA\Property(format: 'date')]`. Keep that distinction.

### Time (the server owns "today")

The household lives at UTC+5 (`APP_TIMEZONE`, `AppTimezone`); PHP and the database run in UTC.

- **Calendar questions** ("today", "how many days until", "the day this instant falls on") go
  through `App\Service\Time\HouseholdCalendar`: `now()` (the clock instant in the household
  zone), `today()`, `daysUntil($date)`, `expiryCutoff($days)`, `parseDate('Y-m-d')`. Day counts
  are returned by the API (`days_until_expiry`, `days_until_due`); the SPA does no day arithmetic.
- **Audit instants set inside entities** (`createdAt`, `updatedAt`, `doneAt`) are `new DatePoint()`
  (Symfony clock, so `mockTime()` controls them in tests).
- **Request dates** (`Y-m-d`) are parsed with `HouseholdCalendar::parseDate()`: fixed format and
  zone, so neither `date.timezone` nor a relative string can move the day.
- **Storage:** instants are `DATETIME_IMMUTABLE` (`TIMESTAMP WITHOUT TIME ZONE`) holding UTC.
  `App\Doctrine\UtcDateTimeImmutableType` (registered over the built-in type in `doctrine.yaml`)
  converts any zone to UTC on write and reads UTC back, query parameters included; the
  normalizer sends UTC. A calendar day (`best_before`, `due_date`, `next_due_date`) is a
  `DATE_IMMUTABLE` column and a `Y-m-d` string on the wire, never an instant.
- **Recurrence** (`Chore`) is household-day maths: pass `HouseholdCalendar::now()` and store the
  resulting day as a date.
- **Rules with a time window are named constants** next to the rule, and the service computes the
  cutoff and passes it to the repository (`TaskService::COMPLETED_VISIBLE_HOURS`,
  `ExpiringStockQuery::DEFAULT_DAYS`, `SendDailyExpirySummaryHandler::WINDOW_DAYS`). Repositories
  never read the clock.
- **Guard:** `tests/Unit/Architecture/ClockUsageTest` fails on argument-less
  `new \DateTime(Immutable)()`, a string literal in `new \DateTime…(…)`/`new DatePoint(…)`
  (`'now'`, `'today'`, `'-3 days'`), and `time()`/`date()`/`strtotime()`/`mktime()`… anywhere in
  `src/` outside `Service/Time/`. Parsing a variable is allowed.

### Messaging

- Transports (`config/packages/messenger.yaml`): `async` and `failed` are Doctrine queues in
  the `messenger_messages` table (`auto_setup: false`; its schema comes from a migration).
  Tests swap both for `in-memory://`.
- Only `SendDailyExpirySummary` is routed to `async`. `StockChangedMessage` stays unrouted on
  purpose: it is handled in the request (`ShoppingListAutoAddTest::*ReconcilesInRequest`,
  `MessageRoutingTest`). Routing a message makes it wait for the `messenger` worker.
- The `messenger` service runs `messenger:consume async scheduler_main`; the scheduled summary
  is handled inside the worker, the manual `app:telegram:send-summary` goes through `async`.

### Category and Location are twins

Category and Location are deliberately parallel (entity, repository, service, controller, request,
response, exceptions): a change to one is expected in the other. The only intended difference is
what counts as usage (a category: its products; a location: products defaulting to it plus stock
entries there). `CategoryLocationContractTest` runs every scenario against both resources.

### Stock and shopping-list rules (one implementation each)

- "Below minimum stock" is `App\Entity\StockLevel::deficit()`/`isLow()`, read by
  `ProductRepository::findStockLevel()`/`findActiveStockLevels()`. Reconciliation and `GET /stocks`
  use it; don't recompute it in SQL, another service or the frontend.
- `ShoppingListService` is the only writer of `ShoppingListItem` (one item per product, merged in
  its `listProduct()`); `tests/Unit/Architecture/ShoppingListItemWriterTest` fails on any other `new ShoppingListItem`.
- FIFO consumption is `StockEntryService::consumeFifo()` (private). Callers outside it consume through
  `consumeStock()` (one location) or `consumeAcrossLocations()` (several products, one transaction,
  `StockChangedMessage` per product after commit); neither leaves dispatching to the caller.

### Configuration (environment variables)

- Every env var the app reads (`%env(...)%` in `config/`, `#[Autowire(env: ...)]` in `src/`)
  must be described in `docs/deployment.md`; `tests/Unit/Config/EnvVarsDocumentedTest.php`
  fails otherwise (it reads `/docs`, mounted by `compose.override.yaml`).
- A setting a deployment may change goes in `.env` (default) **and** `compose.prod.yaml`
  (`${VAR:-default}`, for `php` and, if the worker reads it, `messenger`), so it is not
  only baked into the image by `composer dump-env prod`.
- No defaults in PHP for configured values: wire the parameter in `services.yaml`.
- Telegram "configured" is `App\Service\Telegram\TelegramConfiguration::isConfigured()`;
  "not configured" is `TELEGRAM_DSN=null://null`, nothing else.

## Commands

**IMPORTANT: NEVER run PHP or Composer commands directly on the host machine.** Always use `docker compose exec php` to run commands inside the container.

Use Docker for all composer commands:

```bash
docker compose exec php composer <command>
```

```bash
# Run inside php container
docker compose exec php bin/console <command>

# Common commands
bin/console make:controller
bin/console make:entity
bin/console doctrine:migrations:migrate
bin/console cache:clear
```

## Database

PostgreSQL connection configured via `DATABASE_URL` env var.

```bash
# Access database
docker compose exec database psql -U app -d app
```

## Testing

PHPUnit 13 (`phpunit/phpunit` ^13.1, a dev dependency). Functional tests use Zenstruck Foundry factories +
`ResetDatabase`; the API sits behind an authenticated firewall, so functional tests that hit
`/api/internal/v1/...` must authenticate in `setUp` (`$this->client->loginUser(UserFactory::createOne())`)
and attach a CSRF token on writes (see `ApiTestTrait`).

```bash
# Run tests
make test

# Run specific test
docker compose exec php bin/phpunit tests/SomeTest.php
```

### Mutation Testing

Infection PHP for mutation testing - verifies tests actually catch code changes.

```bash
make mutate
```

Reports saved to `var/infection.log` and `var/infection.html`.

**When to run it (finishing check).** CI does **not** run Infection — it only
runs the `make lint` checks and the test suite. So after any substantial change to business
logic (anything in `src/Service` or `src/Entity` — the configured scope in
`infection.json5`), run a full `make mutate` **once** before considering the work done,
in addition to `make lint`/`make test`. It catches tests that pass but don't actually
assert the behavior they cover. A full pass takes ~5 min; the MSI floor is **90%**
(`minMsi` / `minCoveredMsi`) and the run fails if you drop below it. Trivial changes
(docs, config, plain controller wiring with no new logic) don't need it.

For fast iteration on a single file, scope it: `vendor/bin/infection --filter=src/Service/File.php`.
Reserve the full `make mutate` for the final gate.

## Code Quality

**You MUST run `make lint` before claiming any backend work is complete.** It runs the full
gate in order — `rector → mago format → mago lint → mago analyze → phpstan → deptrac` — the same
six checks CI's Code Quality job runs (CI in check/dry-run mode, `make lint` auto-fixing locally).

**Do NOT substitute a subset** (e.g. bare `mago format && mago lint`). That skips
`mago analyze`, so analyzer-only errors (`invalid-return-statement`, `mixed-argument`, …)
pass locally and then fail CI. `make lint` needs Docker up (rector, phpstan and deptrac run in
the container; mago runs on the host, never in Docker).

Tools configured: Rector, Mago, PHPStan, Deptrac. Run in this order (file-modifying first, then analysis).

### Rector (refactoring)

```bash
docker compose exec php vendor/bin/rector
```

### Mago (format, lint, analyze)

Runs locally (not in container). Uses `mago.toml` for configuration.

```bash
mago format           # Auto-format code
mago format --check   # Check formatting (CI)
mago lint             # Check for issues
mago analyze          # Static analysis
```

mago scans `src` and `tests` only (see `mago.toml` `[source] paths`) — it does NOT touch
`config/`. For genuine vendor/framework type mismatches the analyzer can't reconcile,
suppress with an inline `// @mago-ignore analysis:<rule>` on the line above (e.g.
`analysis:mixed-assignment` for Symfony Console `getOption()`). A rule that a whole directory hits
for one framework reason is scoped in `mago.toml` `[analyzer] ignore` instead (Doctrine
`getResult()` → `mixed-return-statement` in `src/Repository/`). Put a lint suppression on the
method it is about, not the class, unless the rule scores the class itself
(`cyclomatic-complexity`, `kan-defect` on `StockEntryService`).
Prefer a real fix (e.g. an explicit `(string)` cast) when one is clean.

### PHPStan (static analysis)

```bash
docker compose exec php vendor/bin/phpstan analyse
```

### Deptrac (layer rules)

```bash
docker compose exec php vendor/bin/deptrac analyse
```

`deptrac.yaml` enforces the layer rules between `App\` namespaces:

- `Controller` must not use `Repository` or a Doctrine entity manager
  (`EntityManagerInterface`, `ObjectManager`, `ManagerRegistry`); go through a service.
- `Entity` must not use `Request`, `Response`, `Service`, `Controller` or `Repository`. The one
  allowed edge is `#[ORM\Entity(repositoryClass: …)]`, listed per entity under
  `skip_violations`; a new entity adds its own line there.
- `Repository` must not use `Service`, `Controller`, `Request`, `Response`.
- `Service` must not use `Controller`.
- `Request` / `Response` DTOs must not use `Service`, `Repository`, `Controller`.
- `OpenApi` (response envelopes and spec describers) depends on no layer, and only
  `Controller` (plus the uncovered `Security` handlers) may use it: building the HTTP envelope
  is not a service's job.

Other namespaces (`Command`, `Enum`, `Exception`, …) are not layers and are unconstrained.

### Quick Check (all tools)

Just use `make lint` — it runs all of the above in the correct order:

```bash
make lint
```

Note: `config/reference.php` is a Symfony-generated IDE-autocomplete dump (non-deterministic
union ordering, regenerated on every kernel boot). It is **gitignored** — never commit it or
treat its churn as a real change.

## Claude Code Notes

### Permission Issues

Docker creates files as root. If you encounter `EACCES: permission denied` errors when writing files:

1. **Stop execution immediately**
2. Ask the user to run: `sudo chown -R $USER:$USER <repo>/backend`
3. Wait for confirmation before continuing

Do NOT work around this by writing files through Docker exec - it masks the underlying issue and creates inconsistent file ownership.
