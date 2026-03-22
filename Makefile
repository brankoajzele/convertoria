SHELL := /bin/bash
PHPCS_ARGS := --standard=PSR12 --extensions=php --exclude=Generic.Files.LineLength src
DOCKER_UID_GID := $$(id -u):$$(id -g)

.PHONY: help bootstrap-env up down logs composer-install migrate worker test cs cs-fix fixtures-generate shell

help:
	@echo "Convertoria Make targets:"
	@awk 'BEGIN {FS = ":.*## ";} /^[a-zA-Z0-9_.-]+:.*## / {printf "  %-18s %s\n", $$1, $$2}' $(MAKEFILE_LIST)

bootstrap-env: ## Create a local .env from the example if it does not exist.
	@test -f .env || cp .env.example .env

up: bootstrap-env ## Build and start the Docker stack in detached mode.
	docker compose up --build -d --remove-orphans

down: ## Stop the Docker stack.
	docker compose down --remove-orphans

logs: ## Follow Docker Compose logs.
	docker compose logs -f --tail=100

composer-install: ## Install PHP dependencies using the app image.
	docker compose run --rm -u $(DOCKER_UID_GID) app composer install

migrate: ## Run Doctrine migrations inside the app container.
	docker compose exec -u $(DOCKER_UID_GID) app php bin/console doctrine:migrations:migrate --no-interaction

worker: ## Run the Messenger worker in the foreground.
	docker compose exec app php bin/console messenger:consume async -vv

test: ## Run the PHPUnit suite in the app container.
	docker compose run --rm -u $(DOCKER_UID_GID) app vendor/bin/simple-phpunit --testdox --verbose

cs: ## Run PHPCS with the PSR-12 standard against src/ in the PHP 8.5 app container.
	@docker compose run --rm -u $(DOCKER_UID_GID) app vendor/bin/phpcs -q $(PHPCS_ARGS)
	@printf "PHPCS passed for src/\n"

cs-fix: ## Auto-fix PHPCS issues against src/ in the PHP 8.5 app container.
	@docker compose run --rm -u $(DOCKER_UID_GID) app vendor/bin/phpcbf -q $(PHPCS_ARGS)
	@printf "PHPCBF completed for src/\n"

fixtures-generate: ## Generate static customer fixtures in CSV, JSON, XLSX, and ODS.
	docker compose run --rm -u $(DOCKER_UID_GID) app php scripts/generate_sample_fixtures.php

shell: ## Open a shell in the app container.
	docker compose exec app sh
