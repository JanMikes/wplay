# 0004 — Realtime sync by revision polling

* Status: Accepted
* Date: 2026-11-29

## Context
The live table runs on a TV while an admin drives it from a phone; every device must see changes within seconds. Deploys are blue-green (two app generations overlap).

## Decision
`GET /api/state?since=<rev>` polled every 1.5 s (5 s in a hidden tab). One Postgres sequence stamps every write inside a transaction-scoped advisory lock, so revisions become visible in commit order; deletes are tombstones. `/api/state` also returns the server time; the UI keeps a smoothed clock offset for the live timer.

## Alternatives rejected
Mercure in FrankenPHP (per-process hub breaks during the blue-green overlap); long-lived SSE streams (a worker per viewer).

## Consequences
Simple, stateless, survives deploys; ~10 devices × 1 request/1.5 s is far below the edge rate limit.
