# wplay.cz — Hrozen liga: architecture

How the app works **now**. Requirements: `docs/SPEC.md` · domain model + command catalogue: `docs/DOMAIN.md` ·
decisions and the alternatives rejected: `docs/adr/` · operations: `docs/RUNBOOK.md`.
Repo `JanMikes/wplay` · host `lily.srv.thedevs.cz` (infra: `~/www/lily.srv/apps/wplay`, lily decision D112).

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

## 2. Decisions
See `docs/adr/` (0001–0008). Never edit an accepted ADR; supersede it with a new one.

## 3. Architecture

```
browser (index.html + app.js + app.css, self-hosted Montserrat)
  │  READ:  window.claude adapter (public/js/backend.js) — doc(path).get/onSnapshot, collection(c).onSnapshot,
  │         user (isOwner/canEdit = admin, id); polls GET /api/state; wplay.now() = server clock
  │  WRITE: wplay.cmd(name, payload) → POST /api/command/<Name>
  ▼
Traefik (public-edge: crowdsec + sec-headers + rate-limit) → FrankenPHP (Symfony, worker mode)
  ├─ GET  /api/state?since=N          → {rev, now, docs:[{c,id,data|null}], me}     (read model)
  ├─ POST /api/command/<Name>         → CommandRegistry → command bus → handler     (write model)
  ├─ POST /api/auth/login | logout | register | claim | forgot ; GET /api/auth/claim/<token>
  └─ GET  /-/health-check/liveness (no DB) · /-/health-check/readiness (DB)
command bus (Messenger, sync): TransactionMiddleware = one Postgres transaction + the store's advisory
write lock → handler (src/<Area>/<Command>Handler.php) → events after commit (event bus) → mail after response
Postgres 17: document(collection,id,data jsonb,rev,deleted) · app_user · claim_token · sessions
```

* **Business logic = command handlers** (docs/DOMAIN.md has the catalogue). The client sends intents
  (`RecordGameResult`, `LiveTableAction`, `PayOutJackpot`, …), never documents; server-owned values
  (seq, createdAt, jackpot fee snapshot, payout amount, live clock) are computed by handlers.
* **Read model unchanged on purpose:** JSONB documents + revision polling; statistics are computed in the
  browser (spec "Výpočty"). Every stored document passes `Schema::validate` (last line of defence).
* **Revisions in commit order:** writes take a transaction-scoped advisory lock before drawing the next
  revision, so a poller that has seen rev N never misses a write < N. Deletes are tombstones.
* **Live table on server time:** `LiveTableAction` computes with the server clock; `/api/state` returns
  `now`, the UI keeps a smoothed offset (`wplay.now()`), so a TV and phones show the same countdown.
* Errors: 400 malformed payload (`InvalidCommand`), 403 rule refused (`AccessDenied`), body
  `{"code":"invalid_argument","message":…}`; the UI toasts the message.
* Sessions in Postgres (`PdoSessionHandler`, shared by both blue-green generations); remember-me 1 year;
  passwords via Symfony `auto` hasher; login throttled per resolved account + per IP; CSRF = required
  `X-Requested-With: wplay` header on every non-GET + SameSite=Lax; body cap 384 KiB; links built from
  `DEFAULT_URI`, never the Host header.

## 4. Authorization (enforced in handlers via `App\Auth\Actor`)

| Actor | May |
|---|---|
| anyone | read the state (pending players only to admins and themselves), register, claim with a link, request a reset |
| approved player | edit own nick/avatar, vote for self, create/edit/delete own proposals (max 5 open) |
| pending player | sign in and see the own pending profile |
| admin | everything else: tournaments, live table, results, games, jackpot, players, approvals, claim links |

## 5. UI changes vs. the artifact (minimal, deliberate — see SPEC.md "Deliberate deviations")
1. Offline shim → `backend.js` (read adapter + `wplay.cmd`); every `save()` became a command call.
2. Self-hosted Montserrat; strict CSP (`'self'` only); no third-party requests (checked by the E2E).
3. Auth: login = pick your nickname (or "Přihlásit se e-mailem") + password; 2-step registration →
   pending; `#claim-<token>` for claim/reset links; "Zapomenuté heslo"; logout; own e-mail on the profile.
4. Admin: claim link (copy or e-mail), pending registrations (approve/reject), "delete" hides a player.
5. Live-table clock uses `wplay.now()`; the preview/demo stays purely local.
6. Removed: mobile prototype (`openProto`, `.mobsim` rules), offline banner. UI text stays Czech.

## 6. Repository layout (`janmikes/wplay`)
```
Dockerfile · compose.yaml (local dev) · .docker/on-startup.sh
config/ · src/{Bus,Tournament,Jackpot,Game,Player,Account,Auth,Doc,Controller,Console,Mail,Migrations}
public/{index.html via Twig, js/app.js, js/backend.js, css/app.css, fonts/, av/, img/}
tests/{Unit,Handler,Functional,e2e} (PHPUnit handler/HTTP suites against Postgres; Playwright E2E)
.github/workflows/{ci.yml, release.yml}
docs/{ARCHITECTURE,DOMAIN,SPEC,RUNBOOK}.md · docs/adr/
```

## 7. Operations
Onboarding history, deploy, admin bootstrap, data import, backups: `docs/RUNBOOK.md`.

## 8. Mail (own SMTP — Seznam Profi, `info@wplay.cz`)
`MAILER_DSN` lives only in Infisical. Mails: password reset ("Zapomenuté heslo", generic response — no account
enumeration), claim link sent by e-mail from the admin modal, admin notification on a new registration.
A failed send never breaks the action (logged; the admin can still copy the link).

## 9. Quality gates (all in Docker)
* PHPUnit: unit (Json/DeepMerge/DocPath/Schema) + HTTP/DB tests of every rule in §4, auth, claim, promotion, sync, mail.
* PHPStan level 6. `composer audit`.
* Playwright E2E (`tests/e2e/smoke.mjs`, official Playwright image) — anonymous → register → admin approve →
  claim link → tournament → live table → finish → stats → jackpot → proposal + vote → password reset via Mailpit →
  logout; fails on any console error, 5xx, or **any third-party request**. CI runs it against the production image.

## 10. Known limits / backlog
* The UI still recomputes two server rules for display: the jackpot balance (`app.js jackpot()` vs
  `JackpotBalance`) and vote tallies (`gameVotes()` vs `Votes::tally`). They match today (cross-checked by
  `testJackpotBalanceOnTheProductionShapedFixture`); the cleaner follow-up is to publish both from `/api/state`.
* The live-table clock state is computed twice on purpose: by `LiveClock` (authoritative, server time) and by
  `liveOf()/liveCalc()` in `app.js` for rendering between polls; the local `liveAct()` math only drives the
  unsaved demo/preview.
* An open page keeps the identity it loaded at boot: after the session ends elsewhere (password reset on another
  device) it still shows signed-in controls until reloaded; the server refuses its writes. Follow-up: reload `me`
  on a 401/403 from `/api/command`.
