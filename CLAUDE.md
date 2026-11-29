# wplay — Hrozen liga (wplay.cz)

@AGENTS.md
`AGENTS.md` is the Symfony recipe's generic guide; where it disagrees with this file (e.g. how to run tests), this
file wins.

## Read first, when relevant
- `docs/DOMAIN.md` — ubiquitous language, documents, **command catalogue** (who may run what, invariants, events).
- `docs/SPEC.md` — the owner's functional specification (authoritative for behaviour) + deliberate deviations.
- `docs/ARCHITECTURE.md` — how it works now · `docs/adr/` — why (decisions, rejected alternatives).
- `docs/RUNBOOK.md` — deploy, secrets, accounts, data, backups.

## Architecture in one breath
- Writes = intent commands on a sync Messenger bus: `src/<Area>/<Command>.php` (readonly DTO, `fromPayload`)
  + `<Command>Handler.php` (`#[AsMessageHandler(bus: 'command.bus')]`). Handlers check the actor
  (`App\Auth\Actor`), enforce invariants, compute server-owned values. HTTP: `POST /api/command/<Name>`
  (`App\Bus\CommandRegistry`); account flows go through `/api/auth/*`.
- `App\Bus\TransactionMiddleware` runs every handler in one transaction holding the store's write lock; events
  (`EventBus::record`) run after commit; mail after the response.
- Reads = JSONB documents (`App\Doc\DocumentStore`) polled via `GET /api/state`; statistics are computed in the
  browser (`public/js/app.js`). `src/Doc/Schema.php` validates every stored document.

## Commands (everything runs in Docker — host PHP is too old)
`docker compose up -d` · `make test` · `make phpstan` · `make e2e` (UI) · `make e2e-prod` (production image).

## Rules
1. New or changed behaviour = command + handler + handler test (`tests/Handler`) + `docs/DOMAIN.md` entry, in the
   same commit (a test fails when a command is undocumented). A data-shape change also updates `Schema.php`.
2. Write the handler test first and watch it fail; a bug fix starts with a test that reproduces it.
3. Test behaviour and invariants, not coverage numbers. No tests for impossible cases.
4. Never delete, skip or loosen a test, assertion, schema rule or the PHPStan level to make CI green. If a test
   looks wrong, say why and ask.
5. Done = `make test` and `make phpstan` green (+ `make e2e` for UI or flow changes); report the commands you ran
   and their result, not just "tests pass".
6. Pushing to `main` deploys to production. It is allowed, but only with all gates green locally; then watch CI
   and the deploy (`docs/RUNBOOK.md`) and confirm the site.
7. Small, focused commits; no unrelated renames or refactors mixed into a change.
8. Never trust identity or server-owned values from a payload; the client sends intents, not computed results.
9. `public/js/app.js` is the original artifact UI: keep diffs small and readable; writes only via `cmd(...)`.
10. Behaviour that differs from `docs/SPEC.md` goes into its "Deliberate deviations" list.
11. A decision between alternatives gets an ADR in `docs/adr/`; never rewrite an accepted ADR, supersede it.
12. Keep docs in sync in the same commit as the code (`DOMAIN.md`, `ARCHITECTURE.md`, `RUNBOOK.md`).
13. Production holds real league data: migrations are additive, never rewrite or drop documents. No real data in
    git, fixtures or the image; never read or print `.env.local`, exports or secrets.
14. Infra lives in `~/www/lily.srv` (`apps/wplay`); anything on the box or in production data needs the owner's
    explicit OK in chat first, and a lily journal entry.
15. For a large change, plan first (plan mode) and agree the plan before editing.
16. When the same mistake happens twice, fix the setup too (a rule here, a test, or a hook), not only the code.
