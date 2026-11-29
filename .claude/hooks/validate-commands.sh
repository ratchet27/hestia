#!/bin/bash
# PreToolUse hook: blocks Bash commands that break the project's conventions.

set -euo pipefail

json_input=$(cat)

command=$(echo "$json_input" | jq -r '.tool_input.command // empty')
cwd=$(echo "$json_input" | jq -r '.cwd // empty')

if [[ -z "$command" ]]; then
	exit 0
fi

# Block npm/yarn/pnpm in frontend - must use bun
if [[ "$command" =~ ^(npm|yarn|pnpm)[[:space:]] ]] || [[ "$command" =~ [[:space:]](npm|yarn|pnpm)[[:space:]] ]]; then
	if [[ "$cwd" == *"/frontend"* ]] || [[ "$command" == *"frontend"* ]]; then
		echo "BLOCKED: Use 'bun' instead of npm/yarn/pnpm in frontend." >&2
		echo "Example: bun run check, bun install, bun run test:run" >&2
		exit 2
	fi
fi

# Block mago inside Docker - it runs locally
if [[ "$command" =~ "docker".*"mago" ]] || [[ "$command" =~ "docker compose exec".*"mago" ]]; then
	echo "BLOCKED: mago runs locally, not inside Docker." >&2
	echo "Use: cd backend && make lint" >&2
	exit 2
fi

# Block bun outside frontend/
if [[ "$command" =~ ^bun[[:space:]] ]] && [[ "$cwd" != *"/frontend"* ]] && [[ ! "$command" =~ "cd ".*"frontend" ]]; then
	echo "BLOCKED: bun commands must run from frontend directory." >&2
	echo "Use: cd $(git rev-parse --show-toplevel)/frontend && $command" >&2
	exit 2
fi

# Block running php/composer directly on host
if [[ "$command" =~ ^(php|composer)[[:space:]] ]] && [[ ! "$command" =~ "docker" ]]; then
	if [[ "$cwd" == *"/backend"* ]] || [[ "$command" == *"backend"* ]]; then
		echo "BLOCKED: PHP/Composer must run inside Docker container." >&2
		echo "Use: docker compose exec php $command" >&2
		exit 2
	fi
fi

exit 0
