# Finik — система управленческого финансового учёта
# Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
#
# This program is free software: you can redistribute it and/or modify
# it under the terms of the GNU Affero General Public License as published
# by the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
# GNU Affero General Public License for more details.
#
# You should have received a copy of the GNU Affero General Public License
# along with this program. If not, see <https://www.gnu.org/licenses/>.

CLI_ARGS := $(wordlist 2,$(words $(MAKECMDGOALS)),$(MAKECMDGOALS))
$(eval $(sort $(subst :,\:,$(CLI_ARGS))):;@:)

PRIMARY_GOAL := $(firstword $(MAKECMDGOALS))
ifeq ($(PRIMARY_GOAL),)
    PRIMARY_GOAL := help
endif

include docker/.env

IMAGE ?= gitverse.ru/zloizaya/finikerp-app
FRONTEND_IMAGE ?= gitverse.ru/zloizaya/finikerp-frontend
IMAGE_TAG ?= latest
FRONTEND_IMAGE_TAG ?= $(IMAGE_TAG)

export IMAGE FRONTEND_IMAGE IMAGE_TAG FRONTEND_IMAGE_TAG

# Current user ID and group ID except MacOS where it conflicts with Docker abilities
ifeq ($(shell uname), Darwin)
    export UID=1000
    export GID=1000
else
    export UID=$(shell id -u)
    export GID=$(shell id -g)
endif

export COMPOSE_PROJECT_NAME=${STACK_NAME}
DOCKER_COMPOSE_DEV := docker compose -f docker-compose.yaml
DOCKER_COMPOSE_TEST := docker compose -f docker-compose.yaml
# Секреты webhook-ов задаются здесь же: .env в git не попадает, поэтому на
# чистом клоне (или при пустых значениях) webhook-эндпоинты отключены (503),
# а тесты требуют и 503-ветку, и проверку неверного секрета (403).
# -e имеет приоритет над env_file.
TEST_ENV := -e APP_ENV=test -e APP_DEBUG=false -e APP_C3=true -e TELEGRAM_WEBHOOK_SECRET=finik-telegram-secret -e MAX_BOT_TOKEN=finik-max-secret -e BANK_CREDENTIALS_MASTER_KEY=kZLc9uXZzvIfFQlgcIdezWDYZgcco1L9a0JDPR+LNqU=
# Тесты гоняются на отдельной БД: общая с dev-БД база копит остатки прошлых
# прогонов (сироты от упавших сценариев) и ломает агрегаты отчётов.
TEST_DB ?= finance_test
TEST_ENV_DB := -e POSTGRES_DB=$(TEST_DB)

#
# Development
#

ifeq ($(PRIMARY_GOAL),build)
build: ## Build docker images.
	$(DOCKER_COMPOSE_DEV) build $(CLI_ARGS)
endif

ifeq ($(PRIMARY_GOAL),up)
up: ## Up the dev environment.
	$(DOCKER_COMPOSE_DEV) up -d --remove-orphans
endif

ifeq ($(PRIMARY_GOAL),down)
down: ## Down the dev environment.
	$(DOCKER_COMPOSE_DEV) down --remove-orphans
endif

ifeq ($(PRIMARY_GOAL),stop)
stop: ## Stop the dev environment.
	$(DOCKER_COMPOSE_DEV) stop
endif

ifeq ($(PRIMARY_GOAL),clear)
clear: ## Remove development docker containers and volumes.
	$(DOCKER_COMPOSE_DEV) down --volumes --remove-orphans
endif

ifeq ($(PRIMARY_GOAL),shell)
shell: ## Get into container shell.
	$(DOCKER_COMPOSE_DEV) exec app /bin/bash
endif

#
# Tools
#

ifeq ($(PRIMARY_GOAL),yii)
yii: ## Execute Yii command.
	$(DOCKER_COMPOSE_DEV) run --rm app ./yii $(CLI_ARGS)
.PHONY: yii
endif

ifeq ($(PRIMARY_GOAL),composer)
composer: ## Run Composer.
	$(DOCKER_COMPOSE_DEV) run --rm app composer $(CLI_ARGS)
endif

ifeq ($(PRIMARY_GOAL),rector)
rector: ## Run Rector.
	$(DOCKER_COMPOSE_DEV) run --rm app ./vendor/bin/rector $(CLI_ARGS)
endif

ifeq ($(PRIMARY_GOAL),cs-fix)
cs-fix: ## Run PHP CS Fixer.
	$(DOCKER_COMPOSE_DEV) run --rm app ./vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff
endif

#
# Tests and analysis
#

ifeq ($(PRIMARY_GOAL),test)
test: ## Run tests.
	$(DOCKER_COMPOSE_TEST) run --rm $(TEST_ENV) $(TEST_ENV_DB) app sh tests/prepare-db.sh
	$(DOCKER_COMPOSE_TEST) run --rm $(TEST_ENV) $(TEST_ENV_DB) app ./vendor/bin/codecept run $(CLI_ARGS)
endif

# Покрытие кода: Xdebug (в dev-образе, mode=off по умолчанию) включается только
# здесь через XDEBUG_MODE=coverage. По умолчанию гоняется Unit-сьют (работает
# in-process); c3/HTTP-покрытие для Api-сьюта не настроено.
# Пути --coverage-* относительно paths.output (tests/_output).
ifneq ($(filter coverage test-coverage,$(PRIMARY_GOAL)),)
coverage: ## Code coverage (Unit-сьют, Xdebug) → tests/_output/coverage/.
	$(DOCKER_COMPOSE_TEST) run --rm -e XDEBUG_MODE=coverage $(TEST_ENV) $(TEST_ENV_DB) app \
		sh -c 'set -e; rm -rf tests/_output/coverage tests/_output/tests tests/_output/coverage.txt; \
			./vendor/bin/codecept run $(if $(CLI_ARGS),$(CLI_ARGS),Unit) \
				--coverage --coverage-html=coverage \
				--coverage-text=coverage.txt --disable-coverage-php; \
			echo; cat tests/_output/coverage.txt'

test-coverage: coverage ## Alias of coverage.
endif

ifeq ($(PRIMARY_GOAL),codecept)
codecept: ## Run Codeception.
	$(DOCKER_COMPOSE_TEST) run --rm $(TEST_ENV) $(TEST_ENV_DB) app ./vendor/bin/codecept $(CLI_ARGS)
endif

ifeq ($(PRIMARY_GOAL),frontend-test)
frontend-test: ## Frontend unit tests (Vitest + Testing Library).
	$(DOCKER_COMPOSE_DEV) run --rm --no-deps frontend-test sh -c "npx vitest run $(CLI_ARGS)"
.PHONY: frontend-test
endif

ifeq ($(PRIMARY_GOAL),test-frontend)
test-frontend: ## Frontend unit tests (Vitest + Testing Library; alias of frontend-test).
	$(DOCKER_COMPOSE_DEV) run --rm --no-deps frontend-test sh -c "npx vitest run $(CLI_ARGS)"
.PHONY: test-frontend
endif

ifeq ($(PRIMARY_GOAL),frontend-e2e)
frontend-e2e: ## Frontend E2E tests (Playwright; требует запущенный frontend-сервис).
	$(DOCKER_COMPOSE_DEV) run --rm --no-deps e2e
.PHONY: frontend-e2e
endif

ifeq ($(PRIMARY_GOAL),test-e2e)
test-e2e: ## Frontend E2E tests (Playwright; alias of frontend-e2e).
	$(DOCKER_COMPOSE_DEV) run --rm --no-deps e2e
.PHONY: test-e2e
endif

ifeq ($(PRIMARY_GOAL),psalm)
psalm: ## Run Psalm.
	$(DOCKER_COMPOSE_DEV) run --rm app ./vendor/bin/psalm $(CLI_ARGS)
endif

ifeq ($(PRIMARY_GOAL),phpstan)
phpstan: ## Run PHPStan (level 6, см. phpstan.neon).
	$(DOCKER_COMPOSE_DEV) run --rm app ./vendor/bin/phpstan analyse $(CLI_ARGS)
endif

ifeq ($(PRIMARY_GOAL),composer-dependency-analyser)
composer-dependency-analyser: ## Run Composer Dependency Analyser.
	$(DOCKER_COMPOSE_DEV) run --rm app ./vendor/bin/composer-dependency-analyser --config=composer-dependency-analyser.php $(CLI_ARGS)
endif

#
# Production
#

DOCKER_COMPOSE_PROD := docker compose -f docker-compose.prod.yaml

ifeq ($(PRIMARY_GOAL),prod-build)
prod-build: ## Build production backend and frontend images.
	docker build --file docker/Dockerfile.prod --target prod --pull \
		--provenance=false --sbom=false \
		-t ${IMAGE}:${IMAGE_TAG} .
	docker build --file frontend/Dockerfile --pull \
		--provenance=false --sbom=false \
		--build-arg FINIK_API_URL=http://app:80 \
		-t ${FRONTEND_IMAGE}:${FRONTEND_IMAGE_TAG} frontend
endif

ifeq ($(PRIMARY_GOAL),prod-up)
prod-up: ## Pull production images and up the stack.
	$(DOCKER_COMPOSE_PROD) pull
	$(DOCKER_COMPOSE_PROD) up -d --remove-orphans
endif

ifeq ($(PRIMARY_GOAL),prod-down)
prod-down: ## Down the production compose stack.
	$(DOCKER_COMPOSE_PROD) down
endif

ifeq ($(PRIMARY_GOAL),prod-push)
prod-push: ## Push production backend and frontend images.
	docker push ${IMAGE}:${IMAGE_TAG}
	docker push ${FRONTEND_IMAGE}:${FRONTEND_IMAGE_TAG}
endif

#
# Other
#

ifeq ($(PRIMARY_GOAL),help)
help: ## This help.
	@awk 'BEGIN { printf "\nUsage:\n  make \033[36m<target>\033[0m\n" } \
	/^#$$/ { blank = 1; next } \
	blank && /^# [a-zA-Z]/ { printf "\n\033[1m%s\033[0m\n", substr($$0, 3); blank = 0; next } \
	/^[a-zA-Z0-9_-]+:([^=]|$$)/ { \
		split($$0, parts, "##"); \
		target = parts[1]; sub(/:.*/, "", target); \
		desc = parts[2]; \
		gsub(/^[[:space:]]+|[[:space:]]+$$/, "", desc); \
		printf "  \033[36m%-25s\033[0m %s\n", target, desc; \
		blank = 0; \
	}' $(MAKEFILE_LIST)
endif
