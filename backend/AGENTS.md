# Hestia Backend

Symfony 8.1 API on PHP 8.4 and FrankenPHP (Caddy), PostgreSQL 18, Docker Compose for
development. PostgreSQL also holds the Messenger queues; there is no message broker.
The app runs at https://localhost (self-signed cert).

## Session Startup (REQUIRED)

Do not start backend work until the containers are healthy:

1. `docker compose ps`; if they are not running, `make up`.
2. Stuck (e.g. the database waits forever): `make down && make up`.
3. Port 5432 taken by a host PostgreSQL: ask the user to stop it.

## Commands

Never run `php` or `composer` on the host; use the `php` container. `mago` is the reverse:
it runs on the host, never in Docker.

```bash
make up                                           # start the stack (make down stops it)
make test                                         # PHPUnit; one file: docker compose exec php bin/phpunit tests/…
make lint                                         # the full quality gate, see "Code Quality"
make openapi                                      # rewrite openapi.json, see "OpenAPI"
make mutate                                       # Infection, see "Mutation testing"
docker compose exec php composer <command>
docker compose exec php bin/console <command>
docker compose exec database psql -U app -d app
docker compose logs -f php
```

## Layout

```text
src/
├── Controller/Api/Internal/V1/   # one controller per resource, #[Route] attributes
├── Request/                      # input DTOs: Save*Request, Update*Request, *Query
├── Response/<Domain>/            # response DTOs
├── OpenApi/                      # response envelopes, spec describers
├── Service/                      # business logic
├── Entity/, Repository/          # Doctrine; queries live in repositories
└── Exception/<Domain>/           # ApiException subclasses
tests/
├── Unit/, Functional/
└── Factory/                      # Zenstruck Foundry factories
```

## Conventions

### Controller conventions

Route names become operationIds and therefore the generated frontend function names
(`api_products_list` → `getApiProductsList`), so keep one dialect:

- **Route name:** `api_<resource>_<action>`. `<resource>` is the path below `/api/internal/v1`
  without its `{params}`, with `/` and `-` turned into `_` (`/stocks/entries/{uuid}` →
  `stocks_entries`, `/shopping-list/clear-completed` → `shopping_list_clear_completed`). CRUD
  routes append `list`, `show`, `create`, `update` or `delete`; a custom-action path
  (`/chores/{uuid}/done`, `/stocks/add`) already ends in its verb and gets nothing more.
- **Action methods:** `list` (collection GET), `show`, `create`, `update`, `delete`; custom actions
  are named for what they do (`markDone`, `cook`). A controller serving two resources suffixes the
  second one's methods (`StockController::showEntry`).
- **PUT vs PATCH:** a full update is `PUT` with the same `Save*Request` as `POST`. `PATCH` only when
  every body field is optional (`UpdateShoppingItemRequest`, `UpdateStockEntryRequest`) or for a
  bodiless state flip (`PATCH /tasks/{uuid}/done`).
- **Query strings:** always a `#[MapQueryString]` DTO in `src/Request/*Query.php` with a default
  value, never `$request->query->get…()`. A closed set of values is a backed enum
  (`TaskListStatus`), so an unknown value is a 422 and the spec/client get the enum.
- **UUID route parameters:** type-hint `Uuid $uuid` with
  `requirements: ['uuid' => Requirement::UUID_V7]`; no raw regex, no `Uuid::fromString()` in a
  try/catch. A malformed UUID is then a 404 (no route matched).

`ApiConventionsTest` checks the route-name scheme against the HTTP method and that no PATCH
body has a required field.

#### OpenAPI

The spec is committed as `openapi.json` and the frontend client is generated from it, so the
PHP attributes are the contract. CI fails when `openapi.json` is stale (Backend CI) or when
`frontend/src/api/generated` no longer matches it (Frontend Code Quality). `OpenApiSpecTest`
holds the spec to the rules below.

**After any change to a route, a request/response DTO or a response attribute:**

```bash
make openapi                                   # rewrites openapi.json (test env, no web server)
cd ../frontend && bun run generate-api         # regenerates src/api/generated from it
```

Commit both; never edit either by hand.

**Success responses** use the envelope classes in `src/OpenApi/`. Each one is both the
attribute that documents the envelope and the `body()` that builds it, so the two cannot drift:

```php
#[OA\Get(summary: 'Get product', description: 'Returns a single product by its UUID.')]
#[DataResponse(ProductResponse::class, 'Product details')]
#[ProblemResponse(Response::HTTP_NOT_FOUND, 'Product not found (PRODUCT_NOT_FOUND)')]
public function show(Uuid $uuid): JsonResponse
{
    return $this->json(DataResponse::body($this->mapper->map($product, ProductResponse::class)));
}
```

- `DataResponse` → `{ "data": <dto> }`; for a non-200, pass the status to both the attribute and
  `$this->json(…, Response::HTTP_CREATED)`. `ListResponse` → `{ "data": [...], "meta": { "total": n } }`.
  No body: `#[OA\Response(response: 204, description: '...')]`.
- Never write `['data' => ...]` or an inline `OA\JsonContent` envelope by hand, and never put a
  raw array under `data`: give it a response DTO (e.g. `AddStockResultResponse`).
- Document arrays inside DTOs as `list<Dto>`, not `Dto[]` (which the spec renders as "array or
  object keyed by index"), and only when the value really is a list at runtime
  (`ProductResponse::$barcodes` is not).
- Every operation has `#[OA\Get|Post|Put|Patch|Delete]` with `summary` and `description`. Path
  parameters are documented from the route.

**Errors.** Declare only the action's *own* failures, one `#[ProblemResponse(status, description)]`
per status, naming the problem `type`s in the description. Take the status from the exception the
service actually throws (`src/Exception/**`); when one status covers several types, list them all
(`'Validation failed (VALIDATION_ERROR), or the location does not exist (INVALID_LOCATION_REFERENCE)'`).

`PipelineProblemsDescriber` adds the failures every action inherits from the request pipeline:
401 `UNAUTHENTICATED` (path not `PUBLIC_ACCESS` in `security.yaml`), 403 `CSRF_TOKEN_INVALID`
(`CsrfDoubleSubmitSubscriber::protects()`), 400 `BAD_REQUEST` (has `#[MapRequestPayload]`) and
422 `VALIDATION_ERROR` (has `#[MapRequestPayload]` or `#[MapQueryString]`). Don't declare these
yourself unless the same status also has an action-specific cause; such an entry (e.g. a 422 that
also covers `INVALID_*_REFERENCE`) replaces the pipeline one, so its description must mention the
pipeline cause too.

The `ApiProblem` schema is written by hand in `config/packages/nelmio_api_doc.yaml`, because its
PHP properties (`extraData`) are not its wire shape; change it together with
`ApiProblem::jsonSerialize()`.

NelmioApiDocBundle is registered for dev + test only (the `/api/doc` Swagger UI is dev only),
TwigBundle for dev only. Prod code may use the `OpenApi\Attributes` / Nelmio `Model` attribute
classes (they stay in `require`), never a `nelmio_api_doc.*` or Twig service.

### Services and entities

- A service takes the request DTO, not an array of its fields.
- UUID v7 primary keys: `#[ORM\Column(type: UuidType::NAME, unique: true)]`, `Uuid::v7()` in the
  constructor.
- Where an entity tracks them, `createdAt` is set in the constructor and `updatedAt` is nullable,
  set in an `#[ORM\PreUpdate]` callback; both with `new DatePoint()` (see "Time").
- No validation on entities (`Assert\*`, `#[UniqueEntity]`): input rules live on the Request DTOs.
- Unique fields: `#[ORM\Column(unique: true)]` is the only check. Flush through
  `App\Service\UniqueConstraint::flushOr()` and turn the violation into a 409 `*_NAME_TAKEN` /
  `BARCODE_ALREADY_EXISTS` (race-safe, no pre-check). It must be the request's last write: a
  failed flush closes the EntityManager.

### Errors

Every error response, 4xx and 5xx, is an RFC 7807 `ApiProblem` sent as
`application/problem+json`: `title` (generic English, for logs), `type` (stable SCREAMING_SNAKE
code the frontend translates and matches on), `code` (HTTP status), optional `detail` (this
occurrence, e.g. "only 2 available") and flat snake_case `extraData`. Domain errors are an
`ApiException` carrying one.

- `ApiProblem::toResponse()` is the only place a problem becomes a response:
  `ApiExceptionListener` and the security handlers (`JsonAuthenticationEntryPoint`,
  `AuthenticationFailureHandler`, `CsrfDoubleSubmitSubscriber`) all go through it.
- The status is a required constructor argument, a `Response::HTTP_*` constant, never a bare int:
  - 404 = the resource addressed by the **URL** does not exist (`PRODUCT_NOT_FOUND` for
    `/products/{uuid}`). These extend `EntityNotFoundException` and only supply title + type.
  - 409 = the current state conflicts with a well-formed request (name taken, in use,
    insufficient stock, not cookable, product archived).
  - 422 = validation failed, or a reference in the **payload** does not resolve:
    `Exception\Reference\Invalid{Product,Category,Location}ReferenceException`
    (`INVALID_*_REFERENCE`), never the URL's `*_NOT_FOUND`.
- `extraData` keys are snake_case (`usage_count`, `product_name`); `ApiTestTrait::assertErrorResponse`
  enforces it on every problem the functional suite asserts.
- Security problems: 401 `UNAUTHENTICATED` (no session), 401 `INVALID_CREDENTIALS` (bad login),
  403 `CSRF_TOKEN_INVALID`, 429 `TOO_MANY_LOGIN_ATTEMPTS` (with `retry_after_minutes`).
- Per-occurrence text goes in `detail`, not `extraData['message']`. Users see neither `title` nor
  `detail`: the frontend translates `type` (`errors.<TYPE>`), so a new `type` needs a translation
  there, plus the extra fields it interpolates.
- `VALIDATION_ERROR` lists `errors: [{property, violation}]` with `property` as the **wire**
  (snake_case) name; the frontend maps it straight onto form fields.
- Never echo `\Throwable::getMessage()` to the client (see `TelegramController::test`): map to a
  fixed code and let the logger keep the detail.
- Exception classes are `final`.

### DTO property names

`App\Request` and `App\Response` properties are **camelCase** in PHP (`$defaultExpiryDays`); the
wire is snake_case (`default_expiry_days`). The serializer's `camel_case_to_snake_case` name
converter translates both ways: payloads, query strings, responses, the OpenAPI spec and the
`property` of validation errors. Never write a snake_case property, `#[SerializedName]` or a
hand-rolled case conversion; `tests/Unit/Architecture/DtoPropertyNamingTest` fails on any public
property with `_`.

### Response mapping

Turn entities into response DTOs with exactly one of these, by case:

1. **Flat entity → DTO, no computed fields:** Symfony ObjectMapper `#[Map]` on the DTO
   (`CategoryResponse`, `LocationResponse`, `ProductResponse`).
2. **Entity → DTO with computed fields:** a pure static `DTO::fromEntity(Entity $e, …scalars): self`
   (`StockEntryResponse`, `ShoppingItemResponse`, `ChoreResponse`). No services in the factory: if a
   value needs a collaborator (`days_until_expiry` needs `HouseholdCalendar`), the service computes
   the scalar and passes it in, so factories stay unit-testable without a container.
3. **DTO assembled from queries / aggregates** (no single source entity): built in the service
   (`ConsumeResultResponse`, `ProductSummaryResponse`).

Who builds it follows from the mechanism:

- Case 1: the service returns the entity; the controller maps it (`ProductService` → `ProductResponse`).
- Cases 2 and 3: the service returns the response DTO for every method of that resource, writes
  included; the controller never calls `fromEntity` itself.
- A service never returns a mix for one resource, and a controller never fetches a second time to
  build a response. Controllers return DTOs, never inline arrays; DTOs have no `toArray()`.
  Building a nested DTO with its constructor inside a factory or service is composition, not a
  fourth mechanism.

**Find or 404:** `$this->repository->find($id) ?? throw new XNotFoundException($id)` inline when a
service looks the entity up once; a private `getX(Uuid): X` with that one line when it does so more
than once. A public reader that returns the DTO is `show…` (`showEntry`, `RecipeService::show`).
Payload references use the same `?? throw` form (`Invalid*ReferenceException`).

**Dates:** `DateTimeImmutable` fields serialize as ATOM **in UTC** (`DateTimeImmutableNormalizer`);
date-only fields (`best_before`, `due_date`, `next_due_date`) are formatted `Y-m-d` in the
factory/service (so such a DTO is never a plain `#[Map]`) and carry `#[OA\Property(format: 'date')]`.

### Time (the server owns "today")

The household lives at UTC+5 (`APP_TIMEZONE`, `AppTimezone`); PHP and the database run in UTC.

- **Calendar questions** ("today", "days until", "the day this instant falls on") go through
  `App\Service\Time\HouseholdCalendar`: `now()`, `today()`, `daysUntil($date)`,
  `expiryCutoff($days)`, `parseDate('Y-m-d')`. The API returns day counts (`days_until_expiry`,
  `days_until_due`); the SPA does no day arithmetic.
- **Audit instants set inside entities** (`createdAt`, `updatedAt`, `doneAt`) are `new DatePoint()`
  (Symfony clock, so `mockTime()` controls them in tests).
- **Request dates** (`Y-m-d`) are parsed with `HouseholdCalendar::parseDate()`, so neither
  `date.timezone` nor a relative string can move the day.
- **Storage:** instants are `DATETIME_IMMUTABLE` holding UTC; `App\Doctrine\UtcDateTimeImmutableType`
  (registered over the built-in type) converts on write and read, query parameters included. A
  calendar day (`best_before`, `due_date`, `next_due_date`) is a `DATE_IMMUTABLE` column and a
  `Y-m-d` string on the wire, never an instant.
- **Recurrence** (`Chore`) is household-day maths: pass `HouseholdCalendar::now()` and store the
  resulting day as a date.
- **Rules with a time window are named constants** next to the rule; the service computes the
  cutoff and passes it to the repository (`TaskService::COMPLETED_VISIBLE_HOURS`,
  `ExpiringStockQuery::DEFAULT_DAYS`, `SendDailyExpirySummaryHandler::WINDOW_DAYS`). Repositories
  never read the clock.
- `tests/Unit/Architecture/ClockUsageTest` fails on argument-less `new \DateTime(Immutable)()`, a
  string literal in `new \DateTime…(…)`/`new DatePoint(…)`, and `time()`/`date()`/`strtotime()`…
  anywhere in `src/` outside `Service/Time/`. Parsing a variable is allowed.

### Messaging

- `async` and `failed` are Doctrine queues in the `messenger_messages` table
  (`config/packages/messenger.yaml`, `auto_setup: false`; the schema comes from a migration).
  Tests swap both for `in-memory://`.
- Only `SendDailyExpirySummary` is routed to `async`. `StockChangedMessage` stays unrouted on
  purpose, so it is handled in the request (`MessageRoutingTest`,
  `ShoppingListAutoAddTest::*ReconcilesInRequest`). A routed message waits for the worker.
- The `messenger` service runs `messenger:consume async scheduler_main`: the scheduled summary is
  handled inside the worker, the manual `app:telegram:send-summary` goes through `async`.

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
  its `listProduct()`); `tests/Unit/Architecture/ShoppingListItemWriterTest` fails on any other
  `new ShoppingListItem`.
- FIFO consumption is `StockEntryService::consumeFifo()` (private). Callers consume through
  `consumeStock()` (one location) or `consumeAcrossLocations()` (several products, one transaction,
  `StockChangedMessage` per product after commit); neither leaves dispatching to the caller.

### Configuration (environment variables)

- Every env var the app reads (`%env(...)%` in `config/`, `#[Autowire(env: ...)]` in `src/`) must be
  described in `docs/deployment.md`; `tests/Unit/Config/EnvVarsDocumentedTest.php` fails otherwise
  (it reads `/docs`, mounted by `compose.override.yaml`).
- A setting a deployment may change goes in `.env` (default) **and** `compose.prod.yaml`
  (`${VAR:-default}`, for `php` and, if the worker reads it, `messenger`), so it is not only baked
  into the image by `composer dump-env prod`.
- No defaults in PHP for configured values: wire the parameter in `services.yaml`.
- Telegram "configured" is `App\Service\Telegram\TelegramConfiguration::isConfigured()`;
  "not configured" is `TELEGRAM_DSN=null://null`, nothing else.

## Testing

PHPUnit 13. Functional tests use Foundry factories + `ResetDatabase`. The API is behind an
authenticated firewall, so a functional test that hits `/api/internal/v1/...` logs in during
`setUp` (`$this->client->loginUser(UserFactory::createOne())`) and sends a CSRF token on writes
(see `ApiTestTrait`).

### Mutation testing

CI does **not** run Infection. After a substantial change to business logic in its scope
(`src/Service`, `src/Entity`, see `infection.json5`), run a full `make mutate` once before calling
the work done, in addition to `make lint` and `make test`: it catches tests that pass without
asserting the behaviour. It takes about 5 minutes and fails below 90% MSI (`minMsi` /
`minCoveredMsi`). Docs, config and plain controller wiring don't need it. Iterate on one file
with `vendor/bin/infection --filter=src/Service/File.php`. Reports: `var/infection.log`,
`var/infection.html`.

## Code Quality

**Run `make lint` before claiming any backend work is complete.** It runs, in order,
`rector → mago format → mago lint → mago analyze → phpstan → deptrac`: the same six checks as
CI's Code Quality job (CI checks, `make lint` fixes what it can). Never substitute a subset: bare
`mago lint` skips `mago analyze`, whose errors (`invalid-return-statement`, `mixed-argument`, …)
then fail CI. It needs Docker up (rector, phpstan and deptrac run in the container; mago on the
host).

**Mago** scans `src` and `tests` only (`mago.toml` `[source] paths`), not `config/`. Prefer a real
fix (e.g. an explicit `(string)` cast). For a genuine vendor/framework type mismatch, put
`// @mago-ignore analysis:<rule>` on the line above (e.g. `analysis:mixed-assignment` for Console
`getOption()`). A rule that a whole directory hits for one framework reason is scoped in
`mago.toml` `[analyzer] ignore` instead (Doctrine `getResult()` → `mixed-return-statement` in
`src/Repository/`). Put a lint suppression on the method it is about, not the class, unless the
rule scores the class itself (`cyclomatic-complexity`, `kan-defect` on `StockEntryService`).

**Deptrac** (`deptrac.yaml`, an allow-list commented per layer) enforces the layers between `App\`
namespaces. In short: controllers never touch a repository or the entity manager (go through a
service); entities, repositories and DTOs never use a service or controller; `OpenApi` depends on
no layer and only controllers (plus the `Security` handlers) use it, because building the HTTP
envelope is not a service's job. The one entity → repository edge is
`#[ORM\Entity(repositoryClass: …)]`, allowed per entity under `skip_violations`: a new entity adds
its own line there. `Command`, `Enum`, `Exception`, … are not layers.

`config/reference.php` is a generated, gitignored IDE dump: never commit it or treat its churn as
a real change.

## Permission issues

Docker creates files as root. On `EACCES: permission denied` when writing files, stop, ask the
user to run `sudo chown -R $USER:$USER <repo>/backend`, and wait for confirmation. Do not work
around it by writing through `docker compose exec`: that hides the problem and leaves mixed
ownership.
