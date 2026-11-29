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

The paths below resolve from anywhere inside the repo, so use them verbatim instead of guessing a relative path.

| Task | Command |
|------|---------|
| Frontend check (auto-fix) | `cd "$(git rev-parse --show-toplevel)"/frontend && bun run check:write` |
| Frontend check (verify only / CI parity) | `cd "$(git rev-parse --show-toplevel)"/frontend && bun run check` |
| Frontend test | `cd "$(git rev-parse --show-toplevel)"/frontend && bun run test:run` |
| Backend check | `cd "$(git rev-parse --show-toplevel)"/backend && make lint` |
| Backend test | `cd "$(git rev-parse --show-toplevel)"/backend && make test` |
| Regenerate API (spec, then client) | `cd "$(git rev-parse --show-toplevel)"/backend && make openapi && cd ../frontend && bun run generate-api` |

### Common Mistakes to Avoid

- `npm` in the frontend → use `bun`.
- `php` or `composer` on the host → `docker compose exec php …`. `mago` is the reverse: host only, never in Docker.
- Running a frontend `bun run` script outside `frontend/` → use the table above.
- `bun run check` while iterating → `bun run check:write` (fixes and type-checks in one pass); plain `check` only to confirm CI parity.
- A subset of the backend gate (e.g. bare `mago lint`) → always `make lint`, which runs all six CI checks (`backend/AGENTS.md`, "Code Quality").
- Hand-editing `backend/openapi.json` or `frontend/src/api/generated/` → change the PHP attributes/DTOs and regenerate; CI fails when either is stale.
- Committing `backend/config/reference.php` → it is a generated, gitignored IDE dump; ignore its churn.
