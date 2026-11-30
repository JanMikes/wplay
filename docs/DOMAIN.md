# Hrozen liga — domain reference

What the code implements. The source requirements are [`SPEC.md`](SPEC.md) (the original functional
specification, Czech) — this file says how they are modelled, and lists every **command** (write) the
system accepts. A test fails when a command class is missing here.

* **Write side:** intent commands on a synchronous Symfony Messenger bus (`src/<Area>/<Command>.php` +
  `<Command>Handler.php`). Each handler runs in one Postgres transaction holding the document store's
  write lock; it checks who may do it, enforces the invariants and computes every derived value.
  Over HTTP: `POST /api/command/<Name>` with a JSON payload → `{ok, rev, data}`; errors are
  `{code: "invalid_argument", message}` with 400 (malformed payload) or 403 (rule refused).
* **Read side:** documents in collections, served by `GET /api/state?since=<rev>` and polled by the
  UI, which computes all statistics in the browser (spec "Výpočty") — unchanged on purpose.
* **Last line of defence:** every stored document is validated against `src/Doc/Schema.php`
  (known fields only, typed, bounded) — no handler can store an invalid document.

Ids are `[A-Za-z0-9_-]{1,64}`; new ones are a letter + 8 hex chars. Timestamps are Unix **ms** of the
**server** clock. Money is whole CZK.

## Ubiquitous language

| UI (Czech) | Code | Meaning |
|---|---|---|
| Hráč | player (`players/<id>`) | a league member; *skrytý* = `hidden` |
| Čeká na schválení | `pending` | self-registered, not yet approved by an admin |
| Účet | account (`app_user`) | e-mail + password hash, optionally linked to one player; role admin |
| Odkaz pro přihlášení | claim link / claim token | one-time link to claim a player or reset a password |
| Turnaj | tournament | one evening: a sequence of games |
| Hra (typ hry) | game | a poker variant with its own rules and bonus |
| Novinka | `novinka` | a game that is playable only after a successful vote |
| Návrh hry | proposal | a game suggested by a player, being voted on |
| Body za hru | points (`scores[player][game]`) | players knocked out before you (0 … n − 1) |
| Bonus | bonus (`bonus[player][game]`) | count of the game's special achievement |
| Živý stůl | live table (`tournament.live`, `settings.liveId`) | the TV screen: clock, blinds, players |
| Level, blindy | level, `blinds` | blind level; `levelMin` minutes each |
| Time | timeout (`live.times`, `live.timeout`) | a 30 s decision clock, 2× per player per game |
| Vklad, bank, výplatní listina | `buyIn`, bank, `payout` | entry fee; bank = buyIn × players; [1st, 2nd, per-game win] |
| Jackpot / čistá postupka | jackpot (`jackpot/<id>` payouts) | straight-flush bank fed by every tournament |
| Sezóna | season | year of `date` unless `season` is set |

## Documents (the read model)

### Player — `players/<id>`
`nick` (≤ 20, unique case-insensitively, no `@`), `avatar` (0–19), `color`/`glyph` (fallback monogram of
imported players), `hidden`, `pending` (server-owned), `uid` (linked account, server-owned).
A **deleted** player is only hidden — the result history stays (spec "Datový model").

### Tournament — `tournaments/<id>`
`name`, `place` (≤ 80), `date` (`YYYY-MM-DD` or `""`), `season`, `seq`, `createdAt`, `status`
(`planned` | `live` | `done`), `league`, `tiebreakBonus` (legacy, ignored), `gameIds` (play order), `playerIds`, `levelMin`,
`blinds`, `buyIn`, `payout` `[1st, 2nd, per-game]`, `jackpotFee`, `scores` and `bonus`
(player → game → int, a score may be `null` = not played), `live`:
`gameIndex`, `level`, `running`, `startedAt` (server ms the current level started, adjusted for pauses),
`remaining` (ms left while paused), `times` (player → used time calls in this game), `timeout`
(`{p, until, resume}` while a time call runs, else `null`).

### Game — `games/<id>`
`name`, `bonus` (≤ 40), `rules` (≤ 8000, light markup — spec "Formát textu pravidel"), `order`,
`novinka`, `author` (player id of the proposer).

### Proposal — `proposals/<id>` · Vote — `votes/<playerId>`
Proposal: `name`, `bonus`, `rules`, `by` (player), `uid` (account), `ts`.
Vote: `{pid, v: {gameOrProposalId: 1 | 0}}` — one document per player.

### Jackpot payout — `jackpot/<id>`
`pid`, `tid`, `amount`, `ts`.

### Settings — `settings/main` (single document)
`liveId`, `jackpotFee` (default 50), `jackpotStart`, `paySplit2` (last custom split %),
`payouts` (buyIn → players → `[1st, 2nd, per-game]`).

### Accounts (never published) — tables `app_user`, `claim_token`
`app_user`: `email` (unique), password hash (Symfony `auto`: argon2id/bcrypt), roles, `player_id`.
`claim_token`: SHA-256 of the token, target **player** (admin link) or **user** (password reset),
14 days, single use.

## Command catalogue

Who: **admin** = account with `ROLE_ADMIN`; **player** = signed-in account whose linked player is
approved (not hidden, not pending); **anyone** = also anonymous.

### Tournaments (`src/Tournament`)
| Command | Who | Payload | Rules and effects |
|---|---|---|---|
| `CreateTournament` | admin | name, date, gameIds, playerIds, levelMin, blinds, buyIn, payout, league, paySplit? | ≥ 1 playable game (a novinka only once approved — spec "Založení turnaje"), ≥ 2 visible players, real date or `""`. Server sets `seq` = max + 1, `createdAt`, `jackpotFee` = current setting (spec "Jackpot": stored at founding), status `planned`, empty scores. `paySplit` (custom mode) is remembered in `settings.paySplit2` (spec "Výplaty"). Returns `{id}`. |
| `UpdateTournamentSettings` | admin | tournamentId, name, date, levelMin, blinds, league, buyIn, payout | Also for finished tournaments; results untouched. |
| `DeleteTournament` | admin | tournamentId | Clears `settings.liveId` if it was live. |
| `StartLiveTable` | admin | tournamentId | Not for `done`. The previously live tournament goes back to `planned` (spec "Turnaje"); live state reset (game 1, level 1, stopped, full level, no time calls); `settings.liveId` set. |
| `LiveTableAction` | admin | tournamentId, action | Only while `live`. Computed with the **server clock** (TV and phones agree). `toggle` run/pause · `next`/`prev` level (clamped) · `reset` level · `game:N` next game: level 1, stopped, **time calls reset** (spec "Time": 2× per game) · `time:<player>` stops the clock for 30 s — max 2 per player per game, only one at a time · `timeend` resumes if it was running (idempotent). A time call **ends by itself at `until`**: every reader and action treats an expired call as ended and the clock as resumed **from `until`** (an early `timeend` resumes from now) — nobody has to press anything. While a call runs, `toggle`/`next`/`prev`/`reset` are refused ("Běží time"). |
| `RecordGameResult` | admin | tournamentId, playerId, gameId, points (int \| null, **required**), bonus? | Player and game must belong to the tournament; points 0 … n − 1, n = players of the tournament (spec "Výpočty"); an explicit `null` clears (undo of a knock-out), a missing `points` key is a 400; bonus set only when given. |
| `SetBonus` | admin | tournamentId, playerId, gameId, bonus (0–100) | Results editor +/−. |
| `FinishTournament` | admin | tournamentId | Status `done` (counts in statistics), clock stopped, live table cleared. |

### Jackpot (`src/Jackpot`)
| Command | Who | Payload | Rules and effects |
|---|---|---|---|
| `PayOutJackpot` | admin | playerId, tournamentId | Amount = current balance, computed on the server: `jackpotStart` + Σ(tournament `jackpotFee` × its players) − Σ payouts (spec "Jackpot"); refused when ≤ 0. Returns `{id, amount}`. |
| `DeleteJackpotPayout` | admin | payoutId | The money returns to the bank. |
| `UpdateJackpotSettings` | admin | fee, start | Fee applies to tournaments founded from now on. |

### Games, proposals, votes (`src/Game`)
| Command | Who | Payload | Rules and effects |
|---|---|---|---|
| `SaveGame` | admin | gameId?, name, bonus, rules, novinka | Create (new id, last in order) or edit (order kept). |
| `SaveProposal` | player (admin: any) | proposalId?, name, bonus, rules | Server stamps `by`, `uid`, `ts`; only the author or an admin edits; max **5** open proposals per account. Runs promotion. |
| `DeleteProposal` | author or admin | proposalId | |
| `CastVote` | player | gameId, value (1 yes / 0 no) | Only on a proposal or a novinka game; the same vote again withdraws it (spec "Novinky a hlasování"). Runs promotion. |

**Promotion** (`ProposalPromoter`, inside the same transaction after votes, proposals, approvals and
removals): a proposal with YES from ⌊N/2⌋ + 1 active players (N = not hidden, not pending) becomes a
game (`novinka: true`, `author` = proposer) and the proposal is deleted.

### Players (`src/Player`)
| Command | Who | Payload | Rules and effects |
|---|---|---|---|
| `CreatePlayer` | admin | nick, avatar | Returns `{id}`; the person claims it with a claim link. |
| `UpdatePlayerProfile` | admin, or the approved owner | playerId, nick, avatar | Nick unique, 1–20, no `@`; avatar 0–19. |
| `DeletePlayer` | admin | playerId | **Hides** the player (history stays), removes the account link; a non-admin account is deleted (cannot sign in), an admin account only loses the link. Runs promotion. |
| `RejectRegistration` | admin | playerId | Only for a **pending** player: deletes player, account and votes (no history exists). |
| `ApprovePlayer` | admin | playerId | Clears `pending` and `hidden`. Runs promotion. |

### Accounts (`src/Account`)
| Command | Who | Payload | Rules and effects |
|---|---|---|---|
| `RegisterPlayer` | anyone (`/api/auth/register`) | nick, avatar, email, password | Creates the account and a **pending, hidden** player; signs in. Event `PlayerRegistered`. Rate-limited per IP. |
| `ClaimProfile` | anyone with a link (`/api/auth/claim`) | token, email, password | Player token: creates (or resets) the account and links the player. User token: resets that account's password (also admins without a player). Single use; signs in. New credentials **revoke every other unused link** of that account and player (a second reset mail can't be used later). |
| `RequestPasswordReset` | anyone (`/api/auth/forgot`) | email | Same answer whether the e-mail exists or not; mails a user-targeted link (does not cancel admin links). Event `ClaimLinkMailRequested`. |
| `ChangePassword` | signed-in user (`/api/auth/password`) | currentPassword, newPassword | The current password must match; new one ≥ 8 characters. Remember-me cookies on other devices stop working (they are signed with the password); this session is signed in again. Unused reset/claim links of the account are revoked. |
| `IssueClaimLink` | admin | playerId, send | New link for the player (older unused ones die); `send` e-mails it when the account e-mail is known. Returns `{url, expires, email, queued}` — `queued` means the mail was handed over for sending after the response; delivery is not confirmed (failures are logged), so the UI says "se odesílá" and the admin can always copy the link. |

Passwords ≥ 8 characters; e-mails unique (case-insensitive). Sign-in: nickname (picked from the list)
or e-mail + password; throttled per resolved account and per IP.

## Events

Dispatched with `DispatchAfterCurrentBusStamp` — they run **only after the command's transaction
committed**; mails are then sent after the HTTP response (`LeagueMailer` deferral).

| Event | Raised by | Effect |
|---|---|---|
| `PlayerRegistered` | `RegisterPlayer` | e-mail to every admin: a newcomer waits for approval |
| `ClaimLinkMailRequested` | `IssueClaimLink` (send), `RequestPasswordReset` | e-mail with the claim / reset link |

## Statistics (derived in the browser, never stored)

Points, ranking (equal points: more bonuses ranks higher; equal bonuses too: shared place), win rate = points / maximum,
wins, podiums, badges, records, specialists, payouts (auto split 43.3 / 21.7 / 35 %, first two rounded
to 50 Kč, per-game win = 35 % / games rounded down to 10 Kč, remainder to 1st) — exactly as spec
"Výpočty" and "Výplaty"; league statistics count only `done` tournaments with `league ≠ false` in the
selected season and hide hidden players.
