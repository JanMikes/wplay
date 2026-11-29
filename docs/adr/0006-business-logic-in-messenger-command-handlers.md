# 0006 — Business logic in Messenger command handlers (intent commands)

* Status: Accepted
* Date: 2026-11-30

## Context
The first port kept the artifact's generic document writes (`POST /api/doc`) with server-side schema and access checks. Business rules (points, live clock, jackpot amount) were still computed in the browser.

## Decision
The client sends intent commands (`POST /api/command/<Name>`) dispatched on a synchronous Messenger bus. Each handler checks the actor, enforces invariants and computes server-owned values; it runs in one transaction holding the store's write lock (`TransactionMiddleware`); events run after commit, mail after the response. The generic write endpoint is removed. The read model (JSONB documents + polling + client-side statistics) stays as it is.

## Alternatives rejected
Wrap the generic write in a command (a rename, rules still client-side); async Messenger transport (needs a consumer service and adds latency to the live table).

## Consequences
Every rule has one home and a handler test; `docs/DOMAIN.md` is the command catalogue and a test fails when a command is undocumented.
