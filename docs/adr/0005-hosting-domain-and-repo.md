# 0005 — Hosting on lily, wplay.cz, public repo

* Status: Accepted
* Date: 2026-11-29

## Context
The fleet deploys apps to lily via CI → ghcr → HMAC webhook (lily D23); private ghcr packages make the box executor fail with 401.

## Decision
`wplay.cz` canonical, `www` → 301 → apex, Let's Encrypt HTTP-01. Repo `JanMikes/wplay` public with a public ghcr package; no data or secrets in git or the image (secrets in Infisical project `wplay`). Release deploys only CI-green pushes to main of this repo.

## Alternatives rejected
Private repo + box pull token (lily D57 complexity for no gain).

## Consequences
Infra lives in `~/www/lily.srv/apps/wplay` (lily decision D112).
