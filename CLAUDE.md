# wplay — notes for Claude Code

**Start here:** [`docs/DOMAIN.md`](docs/DOMAIN.md) — domain language, documents and the **command catalogue**
(the implemented model). [`docs/SPEC.md`](docs/SPEC.md) — the original functional specification + the
list of deliberate deviations. [`docs/PLAN.md`](docs/PLAN.md) — architecture and decisions. `AGENTS.md` —
Symfony conventions.

## Architecture in one breath
- Writes = **intent commands** on a sync Messenger bus: `src/<Area>/<Command>.php` (readonly DTO,
  `fromPayload`) + `<Command>Handler.php` (`#[AsMessageHandler(bus: 'command.bus')]`). Handlers check the
  actor (`App\Auth\Actor`), enforce invariants, compute server-owned values. HTTP: `POST /api/command/<Name>`
  (`App\Bus\CommandRegistry`); account commands go through `/api/auth/*`.
- Every handler runs in one transaction with the store's write lock (`App\Bus\TransactionMiddleware`);
  events (`EventBus::record`) run after commit; mails after the response.
- Reads = JSONB documents (`App\Doc\DocumentStore`) polled via `GET /api/state`; stats are computed in the
  browser. `src/Doc/Schema.php` validates every stored document.

## Rules
- A new or changed behaviour = command + handler + handler test (`tests/Handler`) + `docs/DOMAIN.md` entry,
  in the same commit (a test fails if a command is undocumented). Data shape change = `Schema.php` too.
- Never trust identity from a payload; never let the client compute what the server owns.
- `public/js/app.js` is the original artifact UI — keep diffs small; writes only via `cmd(...)`.
- Everything runs in Docker: `make test`, `make phpstan`, `make e2e`, `make e2e-prod` (CI = all of them).
- Production holds real league data: migrations are additive, never rewrite or drop documents; never
  commit data exports. Deploy: push to `main` → CI → Release → lily (`~/www/lily.srv/apps/wplay/`).
