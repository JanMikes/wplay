# Architecture decision records

One file per decision: context, decision, rejected alternatives, consequences. Never rewrite an accepted
record — add a new one that supersedes it and update the old one's status line.

| # | Decision | Status |
|---|---|---|
| [0001](0001-stack-symfony-frankenphp-postgres.md) | Stack: Symfony + FrankenPHP + Postgres, original UI kept | Accepted |
| [0002](0002-access-claim-links-and-approval.md) | Access: public read, claim links, admin-approved registration | Accepted |
| [0003](0003-start-empty.md) | Start with an empty league | Superseded by 0008 |
| [0004](0004-sync-by-revision-polling.md) | Realtime sync by revision polling | Accepted |
| [0005](0005-hosting-domain-and-repo.md) | Hosting on lily, wplay.cz, public repo | Accepted |
| [0006](0006-business-logic-in-messenger-command-handlers.md) | Business logic in Messenger command handlers (intent commands) | Accepted |
| [0007](0007-self-hosted-only-and-security-posture.md) | Self-hosted only; server-enforced security | Accepted |
| [0008](0008-import-real-league-data.md) | Import the real league data | Accepted |
