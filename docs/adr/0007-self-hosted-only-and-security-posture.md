# 0007 — Self-hosted only; server-enforced security

* Status: Accepted
* Date: 2026-11-29

## Context
The spec suggested Firebase; the owner wants everything self-hosted and the site secure.

## Decision
No third-party services or assets: own Postgres, own auth (Symfony `auto` password hashing, sessions in Postgres, remember-me), self-hosted fonts, own SMTP (Seznam Profi `info@wplay.cz`). Strict CSP (`'self'`), CSRF header on every non-GET, request-size cap, links from `DEFAULT_URI` only, login throttling per account and IP. The E2E fails on any third-party request.

## Alternatives rejected
Firebase Auth/Firestore (third party); client-side password hashing as in the artifact.

## Consequences
An independent security review (2026-11-29) is covered by regression tests in `tests/Functional/SecurityRegressionTest.php`.
