# Everything runs in Docker (dev stack = compose.yaml).
DC = docker compose
.PHONY: up down test phpstan e2e e2e-admin e2e-prod qa

up:
	$(DC) up -d --wait

down:
	$(DC) down

test:
	$(DC) exec -T web bin/console doctrine:database:create --env=test --if-not-exists -q
	$(DC) exec -T web bin/console doctrine:migrations:migrate -n --env=test -q
	$(DC) exec -T web vendor/bin/phpunit

phpstan:
	$(DC) exec -T web vendor/bin/phpstan analyse --no-progress

e2e-admin:
	printf 'e2e-admin-pass\n' | $(DC) exec -T web bin/console app:user:create-admin e2e-admin@example.test --password-stdin -q

e2e: e2e-admin
	$(DC) --profile e2e run --rm e2e

qa: test phpstan e2e

# Same as CI: E2E against the production image (Dockerfile, APP_ENV=prod, worker mode)
CI = $(DC) -f compose.yaml -f compose.ci.yaml
e2e-prod:
	$(CI) up -d --build --wait --force-recreate web
	printf 'e2e-admin-pass\n' | $(CI) exec -T web bin/console app:user:create-admin e2e-admin@example.test --password-stdin -q
	$(CI) --profile e2e run --rm e2e
	$(DC) up -d --force-recreate web
