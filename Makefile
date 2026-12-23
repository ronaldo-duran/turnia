# SPDX-License-Identifier: AGPL-3.0-only
COMPOSE := docker compose --env-file .env -f infra/docker-compose.yml

.DEFAULT_GOAL := help
.PHONY: help up down seed logs ps config secrets chatwoot-setup chatwoot-smoke reminders up-core reindex test test-backend test-agent lint eval notices api-docs

help: ## Show available commands
	@grep -hE '^[a-z-]+:.*##' $(MAKEFILE_LIST) | awk -F ':.*## ' '{printf "  %-16s %s\n", $$1, $$2}'

.env:
	@infra/scripts/init-env.sh

up: .env ## Build and start the stack
	$(COMPOSE) up -d --build --wait
	$(COMPOSE) exec -T backend php artisan agent:token --from-env

up-core: .env ## Same, without Chatwoot: enough for the panel and the test chat
	$(COMPOSE) up -d --build --wait postgres redis backend agent
	$(COMPOSE) exec -T backend php artisan agent:token --from-env

chatwoot-setup: ## Configure Chatwoot and link its inboxes (repeat it after adding an inbox)
	infra/scripts/chatwoot-setup.sh

chatwoot-smoke: ## Try the whole path through Chatwoot, without WhatsApp
	$(COMPOSE) exec -T agent python - < agent/scripts/chatwoot_smoke.py

down: ## Stop the stack (keeps data)
	$(COMPOSE) down

seed: ## Load the demo data (does nothing if it is already there)
	$(COMPOSE) exec -T backend php artisan db:seed --force

TENANTS ?= vet-demo salon-demo

reindex: ## Rebuild the knowledge index (TENANTS="slug1 slug2")
	$(COMPOSE) exec -T agent python -m app.cli reindex $(TENANTS)

HOURS ?= 24

reminders: ## Send the reminders of the next appointments (TENANTS, HOURS)
	$(COMPOSE) exec -T agent python -m app.cli reminders $(TENANTS) --hours $(HOURS)

logs: ## Follow logs
	$(COMPOSE) logs -f --tail=100

ps: ## Service status
	$(COMPOSE) ps

config: .env ## Validate the compose file
	$(COMPOSE) config --quiet

test: test-backend test-agent ## Run every test suite

BACKEND_RUN := $(COMPOSE) run --rm --no-deps -T --user root --entrypoint "" -v "$(CURDIR)/backend:/var/www/html" -e APP_ENV=testing

test-backend: .env ## Backend tests, against the turnia_test database
	$(COMPOSE) up -d --wait postgres
	$(BACKEND_RUN) backend sh -c "composer install -q -n && php artisan test"

test-agent: .env ## Agent tests, without network or keys
	$(COMPOSE) build agent
	docker run --rm --user root -v "$(CURDIR)/agent:/src:ro" -w /src -e PYTHONDONTWRITEBYTECODE=1 turnia-agent sh -c "cd /srv && uv sync -q --frozen && cd /src && python -m pytest -q -p no:cacheprovider"

AGENT_DEV := docker run --rm --user root -v "$(CURDIR):/repo:ro" -w /repo/agent -e PYTHONDONTWRITEBYTECODE=1 -e RUFF_NO_CACHE=true -e MYPY_CACHE_DIR=/tmp/mypy turnia-agent

lint: .env ## Pint, Larastan, Ruff, mypy and SPDX headers
	infra/scripts/check_spdx.sh
	$(BACKEND_RUN) backend sh -c "composer install -q -n && vendor/bin/pint --test && vendor/bin/phpstan analyse --no-progress --memory-limit=1G"
	$(COMPOSE) build agent
	$(AGENT_DEV) sh -c "cd /srv && uv sync -q --frozen && cd /repo/agent && ruff check . && ruff format --check . && mypy"

notices: ## Regenerate THIRD_PARTY_NOTICES.md (needs uv)
	cd agent && uv run --frozen python ../infra/scripts/third_party_notices.py

EVAL_RUN := EVAL_USER=$(shell id -u):$(shell id -g) $(COMPOSE) --profile eval

eval: .env ## Evaluate the agent with the provider of .env (ARGS="--verbose --only <id>")
	$(COMPOSE) up -d --wait postgres redis
	$(EVAL_RUN) up -d --wait backend-eval
	$(EVAL_RUN) exec -T backend-eval sh -c "php artisan migrate:fresh --seed --force -q && php artisan agent:token --from-env"
	$(EVAL_RUN) run --rm -T --no-deps -v "$(CURDIR)/agent/eval:/srv/eval" agent-eval $(ARGS); \
		status=$$?; $(EVAL_RUN) rm -sf backend-eval; exit $$status

api-docs: .env ## Export the OpenAPI document of the agent API
	$(BACKEND_RUN) -v "$(CURDIR)/docs/api:/docs" backend sh -c "composer install -q -n && php artisan scramble:export --path=/docs/openapi.json"

secrets: ## Scan the full git history for secrets
	docker run --rm -v "$(CURDIR):/repo" ghcr.io/gitleaks/gitleaks:v8.30.1 git /repo --redact
