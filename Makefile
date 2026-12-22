# mail's tasks. They need only Docker.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)
DEV := docker compose -f compose.dev.yaml
RUN := $(DEV) run --rm --no-TTY

.PHONY: test lint check dev-down

test: ## Behat and PHPUnit against a PostgreSQL of its own (no platform needed)
	$(DEV) build -q mail-dev
	$(RUN) mail-dev sh -c 'composer install -q --no-progress && vendor/bin/behat --strict --no-interaction && vendor/bin/phpunit'

lint: ## PHPStan and PHPCS
	$(DEV) build -q mail-dev
	$(RUN) --no-deps mail-dev sh -c 'composer install -q --no-progress && vendor/bin/phpstan analyse --no-progress --memory-limit=1G && vendor/bin/phpcs'

check: test lint

dev-down: ## Stop the standalone PostgreSQL
	$(DEV) --profile tools down -v
