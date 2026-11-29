# 0001 — Stack: Symfony + FrankenPHP + Postgres, original UI kept

* Status: Accepted
* Date: 2026-11-29

## Context
The league app existed only as a single-file Claude artifact (vanilla JS on the artifact's document DB). It must become a self-hosted public site on lily, maintained mostly through Claude Code.

## Decision
Symfony 8.2 / PHP 8.5 on FrankenPHP (`ghcr.io/thedevs-cz/php:8.5`, worker mode) + Postgres 17 — the fleet's standard stack (same deploy, monitoring and backup contracts as sendvery/wtips). The original UI (`public/js/app.js`) is kept with minimal, deliberate patches; the server owns writes and authorization.

## Alternatives rejected
Node/Hono + Postgres (new runtime on the box, no shared tooling); PocketBase (SQLite outside the nightly pg_dump backups, foreign to the fleet); full Twig/Live Components rewrite (several times the work, risk of losing the UI's detail).

## Consequences
One codebase the owner already operates elsewhere; UI fidelity preserved; JS stays dependency-free and build-free.
