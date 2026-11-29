# 0008 — Import the real league data

* Status: Accepted
* Date: 2026-11-30

## Context
The owner confirmed the artifact's data are the real 2026 season and supplied the source spreadsheet.

## Decision
The snapshot (11 tournaments) was verified cell by cell against the spreadsheet (0 differences) and imported on the box via `app:import-snapshot -` after a `pg_dump` backup. Owner-confirmed identity fixes: kangrat/Kandrák = Kandy (merged), Alik = Ali, Lukáš = Jammal. The undated Finále got `season: "2026"`. Data files never enter git or the image.

## Alternatives rejected
Start empty (ADR 0003).

## Consequences
Production holds real data: migrations must be additive and never rewrite documents; tests use sanitised fixtures only.
