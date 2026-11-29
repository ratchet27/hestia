# Hestia - Claude Code Instructions

## GitHub

Use `ratchet27` account for this repo:

```bash
gh auth switch -u ratchet27
```

## Git Commits

Use conventional commits format with signoff:

```bash
git commit -s -m "<type>(<scope>): <description>"
```

Or use the alias:

```bash
git ci -m "<type>(<scope>): <description>"
```

Use the `conventional-commits` skill for format reference.

GPG signing is configured automatically for this repo.

## Project Structure

- **Backend**: See `backend/AGENTS.md` for backend-specific instructions
- **Frontend**: See `frontend/AGENTS.md` for frontend-specific instructions

## Quick Commands

Always run from the correct directory. The paths below resolve from anywhere inside the repo, so use them verbatim instead of guessing a relative path.

| Task | Command |
|------|---------|
| Frontend check (auto-fix) | `cd "$(git rev-parse --show-toplevel)"/frontend && bun run check:write` |
| Frontend check (verify only / CI parity) | `cd "$(git rev-parse --show-toplevel)"/frontend && bun run check` |
| Frontend test | `cd "$(git rev-parse --show-toplevel)"/frontend && bun run test:run` |
| Backend check | `cd "$(git rev-parse --show-toplevel)"/backend && make lint` |
| Backend test | `cd "$(git rev-parse --show-toplevel)"/backend && make test` |
| Regenerate API (spec, then client) | `cd "$(git rev-parse --show-toplevel)"/backend && make openapi && cd ../frontend && bun run generate-api` |

### Common Mistakes to Avoid

- **NEVER** use `npm` in frontend → use `bun`
- **NEVER** run `mago` inside Docker → it runs locally on host
- **NEVER** run `bun run check` without `cd frontend` first
- **Use `bun run check:write` while working** (auto-fixes formatting/lint **and** type-checks in one pass, mirroring how backend `make lint` auto-fixes) — don't run verify-only `bun run check` and then format separately. Reserve plain `bun run check` for confirming CI parity.
- **NEVER** run `php` or `composer` on host → use `docker compose exec php`
- **NEVER** use a subset (e.g. bare `mago format && mago lint`) as the backend gate → run **`make lint`**. It runs `rector → mago format → mago lint → mago analyze → phpstan → deptrac` — the same six checks CI's Code Quality job runs (CI runs each in check mode; `make lint` auto-fixes locally). Any subset skips a gate: bare `mago lint` skips `mago analyze` (analyzer errors like `invalid-return-statement`, `mixed-argument`, …) and also the rector, phpstan and deptrac (layer rules) gates — all pass locally but fail CI.
- **NEVER** hand-edit `backend/openapi.json` or `frontend/src/api/generated/` → both are generator output. Change the PHP attributes/DTOs, then regenerate (table above); CI fails when either is stale.
- **`config/reference.php` is generated** (Symfony IDE-autocomplete dump, non-deterministic union ordering) and **gitignored** — never commit it or treat its churn as a real change.
