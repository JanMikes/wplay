# wplay.cz — Hrozen liga: standalone app plan

Status: **approved decisions** (2026-11-29) — domain model: `docs/DOMAIN.md` · Owner: Jan Mikeš · Repo: `janmikes/wplay` · Host: `lily.srv.thedevs.cz`

## 1. What the app is

*Hrozen liga* is a Czech home poker league app, first built as a single-file Claude artifact
(vanilla JS, ~670 lines of app code, Montserrat, 20 avatars + an auth illustration). Its screens:

| Route | Screen | Notes |
|---|---|---|
| `#domu` | Home | season picker, player of the season (best win rate), points king, last tournament, leaderboard, player cards |
| `#zive` | Live table (TV) | blinds timer (level length + structure per tournament), current game of the night, players in/out, knockout/winner popups with points + bonus, 2× "time" call (30 s) per player, bank + payouts, jackpot balance, fullscreen; preview/demo mode |
| `#turnaje`, `#turnaj-<id>` | Tournaments | create (games in click order, players present, buy-in 1000/500, payout split auto 43.3/21.7/35 % or custom), score table (points per game = placing, bonuses, tiebreak by bonuses), go live, finish, edit, delete |
| `#hraci`, `#hrac-<id>` | Players | cards, badges (king, points, iron, bonus, second, killer, hunter/specialist, streak, flush), KPIs, per-game win rate, head-to-head, bonus breakdown, history |
| `#statistiky` | Stats | leaderboard, records, game specialists, bonus table, podiums |
| `#hry` | Games & jackpot | jackpot ("čistá postupka" bank: fee per player per new tournament, payouts ledger), game catalogue with rich rules + animated demos, member proposals of new games with majority voting → auto-promotion |
| `#profil` | My profile | own player, edit nick/avatar, own proposals |

**Data model** (document store, as the artifact used it): `players`, `tournaments` (with nested
`scores[player][game]`, `bonus[player][game]`, `live{gameIndex,level,running,startedAt,remaining,times,timeout}`),
`games`, `settings/main` (`liveId`, `paySplit2`, `jackpotFee`, `jackpotStart`), `jackpot`, `proposals`, `votes`.
All statistics are computed client-side from these docs.

## 2. Decisions (with the alternatives considered)

| # | Decision | Chosen | Rejected (why) |
|---|---|---|---|
| W1 | Stack | **Symfony 8 / PHP 8.5 / FrankenPHP (`ghcr.io/thedevs-cz/php:8.5`) + Postgres 17**, the existing UI kept nearly verbatim behind a server doc-store API | Node/Hono (new runtime on the box, no shared tooling) · PocketBase (SQLite outside Contract H backups, foreign) · full Twig rewrite (several × the work, fidelity loss) |
| W2 | Access | **Public read**; existing/admin-created players get a **one-time claim link** from an admin; self-registration is allowed but the new player is **pending** (hidden, can't vote/play) until an admin approves; admins are a role on the user (bootstrap via console) | open nickname claim (account takeover) · login-only site (TV needs a login) |
| W3 | Data | **Start empty** except the **game catalogue** (10 games: rules + bonuses — content, not personal data) and default settings. Optional on-box importer for the artifact snapshot (`bin/console app:import-snapshot <file>`); the snapshot file is **never committed** | wait for a full export (owner's org blocks reading its artifact DB from Claude Code; a copied artifact has an empty DB) |
| W4 | Realtime | **Revision polling** `GET /api/state?since=<rev>` every 1.5 s (5 s when the tab is hidden). One Postgres sequence stamps every write; deletes are tombstones | Mercure in FrankenPHP (per-process hub breaks during the blue-green 2N overlap) · SSE long streams (hold a worker per viewer) |
| W5 | Domain | `wplay.cz` canonical, `www.wplay.cz` → 301 → apex, both `le` HTTP-01 | — |
| W6 | Repo | `janmikes/wplay` **public** (matches the fleet; ghcr package must be public for the D23 executor) | private repo + pull token (box executor can't read `/root/.docker`) |

## 3. Architecture

```
browser (index.html + app.js + app.css, self-hosted Montserrat)
  │  window.claude adapter (public/js/backend.js) — same API the artifact used:
  │    claude.use('db')   → doc(path).get/set/update/delete/onSnapshot, collection(c).onSnapshot
  │    claude.use('user') → isOwner/canEdit (= admin), can('data.write') (= signed in), id()
  ▼
Traefik (public-edge: crowdsec + sec-headers + rate-limit) → FrankenPHP (Symfony, worker mode)
  ├─ GET  /api/state?since=N   → {rev, now, docs:[{c,id,data|null}], me}
  ├─ POST /api/doc             → {path, op: set|merge|delete, data} — server-side rules (§4), deep merge
  ├─ POST /api/auth/login | logout | register | claim ; GET /api/auth/me
  ├─ POST /api/admin/claim-link {playerId} · POST /api/admin/approve {playerId}
  └─ GET  /-/health-check/liveness (no DB) · /-/health-check/readiness (DB)
Postgres 17: document(collection,id,data jsonb,rev,deleted) · app_user · claim_token · sessions
```

* **Deep merge semantics are reproduced server-side** exactly like the artifact's `update` (objects merge
  recursively, arrays/scalars/`null` replace) — score writes send only `{scores:{p:{g:v}}}`.
* Denied writes return `{"code":"invalid_argument"}` (403) — the UI toasts "Nemáš oprávnění k zápisu".
* **Server-side game promotion**: after a vote/proposal write, the server promotes approved proposals into
  `games` (was `promote()` in the admin's browser). The time-call auto-end stays client-side (admin device).
* Sessions in Postgres (`PdoSessionHandler`) so both blue-green generations share them; remember-me 1 year.
  Passwords: Symfony `auto` hasher (argon2id/bcrypt). Login throttling. JSON-only POSTs + SameSite=Lax cookie
  + required `X-Requested-With` header = CSRF protection.
* No user identity ever comes from the client: `players.uid`, `proposals.uid/by`, `votes` ownership are set
  and checked by the server. Emails live only in `app_user`, never in the public state.

## 4. Authorization rules (server-enforced)

| Collection | Read | Write |
|---|---|---|
| `tournaments`, `games`, `settings`, `jackpot` | public | admin |
| `players` | public (pending players only to admins and themselves) | admin: any · user: **own** player, only `nick`/`avatar` (nick unique) · create only via register/admin |
| `votes/<playerId>` | public | the signed-in, approved owner of that player; body `{pid, v:{gameId:0|1}}` |
| `proposals/<id>` | public | approved user: create (server stamps `by`, `uid`, `ts`), edit/delete own · admin: any |
| `emails` | — (dropped; emails live in `app_user`) | — |

## 5. UI changes vs. the artifact (minimal, deliberate)
1. Offline shim → `backend.js` adapter; Google Fonts → self-hosted Montserrat (no third-party requests).
2. Auth modal rewritten against the server: **login** (nickname or e-mail + password), **registration**
   (nick, avatar, e-mail, password → pending), **claim** route `#claim-<token>` (set e-mail + password).
   Removed: client-side password hashing, "first login creates a password" open-claim flow, Claude user ids.
3. Profile: logout; "waiting for approval" state. Admin: "Odkaz pro přihlášení" (copy claim link) on a
   player, list of pending registrations with Approve. Admin "new player" form no longer asks for an e-mail.
4. Dropped dev-only bits: mobile prototype simulator, offline banner. Kept: live-table preview/demo.
5. Data/UI text stays Czech; `<html lang="cs">`.

## 6. Repository layout (`janmikes/wplay`)
```
Dockerfile · compose.yaml (local dev) · .docker/on-startup.sh
config/ (PHP config only) · migrations/ · src/{Controller,Doc,Auth,Command,Entity}
public/{index.html via Twig, js/app.js, js/backend.js, css/app.css, fonts/, av/, img/}
tests/ (PHPUnit: merge, rules, auth/claim/approve, sync, promotion)
.github/workflows/{ci.yml, release.yml}
docs/PLAN.md (this file)
```

## 7. Lily onboarding (infra repo `~/www/lily.srv`, per CLAUDE.md runbook)
1. `deploy/add-app.sh --app wplay --repo janmikes/wplay --domain wplay.cz --health /-/health-check/liveness`
   → `apps/wplay/{compose.yaml,deploy.sh}` then hand-edit: Postgres 17 **digest-pinned** (D58) on external volume
   `wplay_pgdata`, `backup.pg*` labels (Contract H), web `mem_limit`, healthcheck, `blackbox.url`, www→apex redirect
   router, `public-edge@file`. Add the `deploy/reconcile.manifest` class-D row.
2. **Infisical** project `wplay` / env `prod`: `APP_SECRET`, `POSTGRES_PASSWORD`, `DATABASE_URL` (host `db`).
3. **Box** (each needs an explicit yes): append `WPLAY_DEPLOY_WEBHOOK_SECRET` to `/srv/webhook/secrets.env`,
   re-render hooks (`/srv/webhook/deploy.sh`). GH secret `DEPLOY_WEBHOOK_SECRET` on `janmikes/wplay`.
4. Docs in lily.srv: `docs/journal.md` entry, a new `Dxx` in `docs/decisions.md`, `docs/software.md`/apps list as the fleet does.

## 8. Delivery order (first deploy)
1. App code + tests green locally (in the thedevs php 8.5 image) → create GitHub repo, push → CI green, image built.
2. Make the ghcr package **public** (GitHub UI; private ⇒ executor 401).
3. Infisical project + secrets; box webhook secret + hook render; infra app def pushed (reconciler delivers `/srv/wplay`).
4. DNS: `wplay.cz` A + `www.wplay.cz` CNAME → lily (operator) — **must resolve before** the first deploy (HTTP-01).
5. Deploy (push to main or re-run Release) → verify: TLS on both hosts, www 301, health 200, blackbox probe 1,
   backup label discovered.
6. Bootstrap admin on the box: `docker compose exec web bin/console app:user:create-admin` (interactive).
7. Smoke test: create player → claim link → login on phone → create tournament → live table on TV → finish.

## 9. Mail (own SMTP — Seznam Profi, `info@wplay.cz`)
`MAILER_DSN` lives only in Infisical. Mails: password reset ("Zapomenuté heslo", generic response — no account
enumeration), claim link sent by e-mail from the admin modal, admin notification on a new registration.
A failed send never breaks the action (logged; the admin can still copy the link).

## 10. Quality gates (all in Docker)
* PHPUnit: unit (Json/DeepMerge/DocPath/Schema) + HTTP/DB tests of every rule in §4, auth, claim, promotion, sync, mail.
* PHPStan level 6. `composer audit`.
* Playwright E2E (`tests/e2e/smoke.mjs`, official Playwright image) — anonymous → register → admin approve →
  claim link → tournament → live table → finish → stats → jackpot → proposal + vote → password reset via Mailpit →
  logout; fails on any console error, 5xx, or **any third-party request**. CI runs it against the production image.

## 11. Known limits / backlog
* The live timer uses each device's own clock (as the artifact did); the API returns `now` so a clock-offset
  correction can be added if a TV drifts.
