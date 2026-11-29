.PHONY: up down lint test mutate openapi

up:
	docker compose up -d

down:
	docker compose down

lint:
	docker compose exec php vendor/bin/rector
	mago format
	mago lint
	mago analyze
	docker compose exec php vendor/bin/phpstan analyse --memory-limit=512M
	docker compose exec php vendor/bin/deptrac analyse --no-progress

test:
	docker compose exec php bin/phpunit

# Dumped in the test env (no .env.local, no web server needed); CI fails if it is stale.
openapi:
	docker compose exec -T php bin/console --env=test nelmio:apidoc:dump --format=json > openapi.json.tmp
	mv openapi.json.tmp openapi.json

# Coverage runs under pcov, not Xdebug (faster).
# - XDEBUG_MODE=coverage makes Infection's xdebug-handler restart the process without
#   Xdebug (it skips the restart when the mode is off).
# - --initial-tests-php-options enables pcov (dormant by default, see
#   frankenphp/conf.d/20-app.dev.ini) for the initial coverage run only.
mutate:
	docker compose exec -e XDEBUG_MODE=coverage php vendor/bin/infection --show-mutations \
		--initial-tests-php-options="-d pcov.enabled=1"
