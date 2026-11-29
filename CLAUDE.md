# wplay — notes for Claude Code

Read `AGENTS.md` (Symfony conventions), `docs/DOMAIN.md` (domain model) and `docs/PLAN.md` (architecture).

- **Everything runs in Docker** (`compose.yaml`); host PHP is too old. Use `make test`, `make phpstan`, `make e2e`.
- Every change to data shapes must update `src/Doc/Schema.php`, `docs/DOMAIN.md` and tests together.
- Authorization lives server-side in `src/Doc/AccessPolicy.php`; never trust identity fields from the client.
- `public/js/app.js` is the original artifact UI with minimal, deliberate patches — keep diffs small.
- Never commit league data exports (personal data). Import them on the box via `app:import-snapshot -`.
- Deploy: push to `main` → CI → Release (TheDevs-cz/ci `_ship.yml`) → lily webhook. Infra lives in `~/www/lily.srv/apps/wplay/`.
