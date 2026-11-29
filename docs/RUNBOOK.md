# wplay — runbook

Production: `https://wplay.cz` on `lily.srv.thedevs.cz`, stack in `/srv/wplay` (definition versioned in
`~/www/lily.srv/apps/wplay`, lily decision D112). Every change on the box is logged in lily's `docs/journal.md`.
Anything that changes the box or production data needs the owner's explicit OK first.

## Deploy
Push to `main` → **CI** (PHPUnit, PHPStan, Playwright E2E on the production image) → **Release** builds
`ghcr.io/janmikes/wplay:sha-<sha>` and HMAC-triggers `https://deploy.lily.srv.thedevs.cz/hooks/wplay` → the box runs
`/srv/wplay/deploy.sh <tag>` (`dump_secrets` from Infisical → pull → `db` up → blue-green `rollout web`).
Migrations and the idempotent game-catalogue seed run on container boot (`.docker/on-startup.sh`).

Check a deploy (read-only):
```bash
gh run list --repo JanMikes/wplay --limit 4
ssh root@lily.srv.thedevs.cz 'journalctl -u lily-deploy-runner -n 30 --no-pager | grep wplay'
curl -s -o /dev/null -w '%{http_code}\n' https://wplay.cz/-/health-check/readiness
```
Roll back: re-run an older Release, or on the box `cd /srv/wplay && ./deploy.sh sha-<older sha>` (migrations are
additive, so the previous image runs on the newer schema).

## Secrets (Infisical project `wplay`, env `prod`)
`APP_SECRET`, `POSTGRES_PASSWORD`, `DATABASE_URL`, `SESSION_DSN`, `MAILER_DSN` (Seznam Profi `info@wplay.cz`,
implicit TLS :465). Rendered to `/srv/wplay/.env` (0600) at every deploy. How to change one: lily `docs/secrets.md`
(machine identity writes from a `/dev/shm` file; never print values).

## Accounts
* League admin: player **Jammal**, `lukas@wantoo.cz`. More admins / reset an admin password (interactive, the
  password never goes to argv or chat logs):
  ```bash
  ssh -t root@lily.srv.thedevs.cz 'cd /srv/wplay && docker compose exec web bin/console app:user:create-admin <email> [--player=<id>]'
  ```
  Revoke: `... app:user:create-admin <email> --revoke`.
* Players get access through an admin claim link (Hráči → player → "Odkaz pro přihlášení"); a forgotten
  password is reset by the player via "Zapomenuté heslo" (e-mail link).

## Data
* Real league data since 2026-11-30 (ADR 0008). Backups: nightly `pg_dump` via the lily Contract H labels on
  `wplay-db-1`; ad-hoc backups in `/var/backups/wplay/` (0600).
* Ad-hoc backup before any data operation:
  `ssh root@lily.srv.thedevs.cz 'cd /srv/wplay && docker compose exec -T db pg_dump -U wplay -Fc wplay' > wplay-$(date +%F).dump`
  — keep it out of the repo.
* Import an artifact-format export (never commit it): `ssh root@lily.srv.thedevs.cz 'cd /srv/wplay && docker compose exec -T web bin/console app:import-snapshot -' < export.json`
  (refuses when tournaments exist unless `--force`).

## Monitoring
lily autodiscovers: container health, blackbox probes of `https://wplay.cz/-/health-check/liveness` and the TLS
cert (`probe_success`), backups via labels. Logs: Loki `app="wplay"`.

## Local development
`docker compose up -d` → http://localhost:8088 (Mailpit http://localhost:8035). Gates: `make test`,
`make phpstan`, `make e2e`, `make e2e-prod`.
