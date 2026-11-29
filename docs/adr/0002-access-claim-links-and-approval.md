# 0002 — Access: public read, claim links, admin-approved registration

* Status: Accepted
* Date: 2026-11-29

## Context
The artifact was gated by sharing; the spec lets a passwordless existing player set a password at first login. On the open internet that lets anyone take over an unclaimed profile, and open registration lets strangers shift the voting majority.

## Decision
Everything is publicly readable. Existing/admin-created players get a one-time claim link (copy or e-mail) from an admin. Self-registration is allowed but the new player is pending (hidden, cannot vote or play) until an admin approves. Admin is a role on the account (`app:user:create-admin`).

## Alternatives rejected
Open first-login claim as in the spec (account takeover); login-only site (the TV live table would need a login).

## Consequences
Recorded as a deliberate deviation in `docs/SPEC.md`. Admins carry a little onboarding work (send links, approve).
