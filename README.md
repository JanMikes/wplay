# wplay.cz — Hrozen liga

Self-hosted web app of the *Hrozen liga* home poker league: tournaments, a live TV table with blinds timer,
player statistics and badges, game catalogue with voting on new games, and the straight-flush jackpot.

* **Stack:** Symfony 8.2 · PHP 8.5 · FrankenPHP (`ghcr.io/thedevs-cz/php:8.5`) · PostgreSQL 17. The UI is a
  dependency-free vanilla JS single page (`public/js/app.js`) talking to a small JSON API (`public/js/backend.js`).
* **Self-hosted, no third parties:** own database, own auth (argon2/bcrypt, Postgres sessions, remember-me),
  self-hosted fonts, own SMTP; the strict Content-Security-Policy allows `'self'` only.
* Domain model: [`docs/DOMAIN.md`](docs/DOMAIN.md) · Architecture & decisions: [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md)

## Develop — everything runs in Docker
```bash
docker compose up -d          # app http://localhost:8088 · Mailpit http://localhost:8035
make test                     # PHPUnit (unit + HTTP/DB, rolls back per test)
make phpstan                  # static analysis, level 6
make e2e                      # Playwright UI smoke test against the dev stack
make e2e-prod                 # the same against the production image (what CI runs)
printf 'pass1234\n' | docker compose exec -T web bin/console app:user:create-admin you@example.com --password-stdin
```

## Production
Deployed to `lily.srv.thedevs.cz` (stack definition in the lily.srv infra repo, `apps/wplay/`). A push to `main` runs
CI (PHPUnit, PHPStan, E2E on the production image); on success **Release** builds `ghcr.io/janmikes/wplay` and
triggers the box deploy webhook. Secrets (`APP_SECRET`, `DATABASE_URL`, `SESSION_DSN`, `POSTGRES_PASSWORD`,
`MAILER_DSN`) live in Infisical project `wplay` (env `prod`) and are rendered to `/srv/wplay/.env` at deploy time.

Useful commands on the box (`/srv/wplay`):
```bash
docker compose exec web bin/console app:user:create-admin you@example.com          # first admin (asks for password)
docker compose exec -T web bin/console app:import-snapshot - < export.json         # optional: import artifact data
```
