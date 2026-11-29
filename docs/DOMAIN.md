# Hrozen liga — domain model

The league is a set of **documents** grouped in **collections**. The server enforces every shape below on every
write (`src/Doc/Schema.php`, admins included): unknown fields are rejected, types and bounds are checked.
All statistics (rankings, badges, records, jackpot balance) are **derived** in the UI from these documents and
are never stored.

Ids are `[A-Za-z0-9_-]{1,64}`. Timestamps are Unix milliseconds. Money is whole CZK.

## Player — `players/<id>`
| Field | Type | Meaning |
|---|---|---|
| `nick` | string ≤ 20, unique (case-insensitive) | display name, also a login identifier |
| `avatar` | int 0–19 | one of the 20 portraits (`public/av/aNN.webp`) |
| `color`, `glyph` | int | fallback monogram avatar (imported legacy players) |
| `hidden` | bool | out of lists, stats, votes and tournament setup |
| `pending` | bool | self-registered, waiting for an admin (server-owned) |
| `uid` | id | the linked account (server-owned) |

## Tournament — `tournaments/<id>`
One poker evening. A tournament is a sequence of **games** (game types, in order); in each game every
player gets **placing points** (winner = players − 1, first out = 0) and optionally **bonuses**.

| Field | Type | Meaning |
|---|---|---|
| `name`, `place` | string ≤ 80 | |
| `date` | `YYYY-MM-DD` or `""` | season = year of the date unless `season` is set |
| `season` | string ≤ 9 | explicit season override |
| `seq` | int | ordering (creation order) |
| `createdAt` | ts | also orders jackpot ledger entries |
| `status` | `planned` \| `live` \| `done` | only `done` counts in statistics |
| `league` | bool | counts towards the league table |
| `tiebreakBonus` | bool | equal points → more bonuses ranks higher |
| `gameIds` | list of game ids (≤ 30) | the evening's games, in play order |
| `playerIds` | list of player ids (≤ 60) | who is present |
| `scores` | map player → map game → int 0–100 \| null | placing points (`null` = not played yet) |
| `bonus` | map player → map game → int 0–100 | bonus count (e.g. knock-outs, "2:0") |
| `levelMin` | number | blind level length in minutes |
| `blinds` | string ≤ 600 | comma-separated `SB/BB` levels |
| `buyIn` | int \| null | entry per player; bank = buyIn × players |
| `payout` | `[1st, 2nd, per-game win]` (int \| null) | payout list |
| `jackpotFee` | int | per-player contribution to the jackpot when the tournament was created |
| `live` | object | live-table state (below) |

`live`: `gameIndex` (current game), `level` (blind level), `running`, `startedAt` (ts the current level
started, adjusted for pauses), `remaining` (ms left when paused), `times` (map player → used "time" calls, max 2),
`timeout` (`{p, until, resume}` while a 30 s time call runs, else null).

Tournament ranking: sum of points → rank; ties share a rank (broken by bonuses if `tiebreakBonus`).
Win rate ("úspěšnost") = points / maximum possible points over the season.

## Game type — `games/<id>`
| Field | Type | Meaning |
|---|---|---|
| `name` | string ≤ 40 | |
| `bonus` | string ≤ 40 | name of the bonus this game awards |
| `rules` | string ≤ 8000 | rules in a light markup (numbered steps, `→` highlights, `+` tips, `!` warnings, `Label: text` boxes) |
| `order` | number | catalogue order |
| `novinka` | bool | new game: playable only once a majority of active players voted YES |
| `author` | player id \| null | who proposed it |

## Game proposal — `proposals/<id>` and vote — `votes/<playerId>`
A signed-in, approved player proposes a game (`name`, `bonus`, `rules`; the server stamps `by` = player,
`uid` = account, `ts`). Each player has one vote document `{pid, v: {gameOrProposalId: 1 (yes) | 0 (no)}}`.
When YES votes reach a majority of active (not hidden, not pending) players — `floor(N/2)+1` — the server
**promotes** the proposal into `games` (`novinka: true`) and deletes the proposal.

## Jackpot — `jackpot/<id>` ("čistá postupka", straight flush bank)
Every tournament adds `jackpotFee × players` to the bank. A payout document `{pid, tid, amount, ts}` records
who hit the straight flush and took the whole bank. Balance = `settings.jackpotStart` + contributions − payouts.

## Settings — `settings/main` (single document)
`liveId` (tournament on the live table, `""` = none), `paySplit2` (custom payout split %, 3 numbers),
`jackpotFee` (default contribution for new tournaments), `jackpotStart` (opening balance).

## Accounts (not documents — table `app_user`, never published)
`email` (unique), password hash (argon2id/bcrypt via Symfony `auto`), roles (`ROLE_ADMIN`), linked `player_id`.
**Claim tokens** (`claim_token`, stored as SHA-256 only): one-time, 14-day links that link an account to a
player or reset its password; a new link invalidates older ones for the same player.

## Who may do what
| Actor | Can |
|---|---|
| Anyone | read everything public (pending players excluded); register (→ pending player); use a claim link; request a password reset e-mail |
| Approved player | edit own `nick`/`avatar`; vote for self; create/edit/delete own proposals (max 5 open) |
| Pending player | sign in, see own pending profile; nothing else |
| Admin | write tournaments, games, settings, jackpot, players (except server-owned `uid`/`pending`); approve/reject registrations; issue claim links (copy or e-mail) |
