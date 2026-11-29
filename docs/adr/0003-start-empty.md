# 0003 — Start with an empty league

* Status: Superseded by 0008
* Date: 2026-11-29

## Context
The live artifact database could not be read from Claude Code (cross-org); a copied artifact has an empty DB.

## Decision
Start empty except the game catalogue and default settings; keep an on-box importer.

## Alternatives rejected
Import the embedded snapshot immediately.

## Consequences
Superseded the next day: the owner confirmed the snapshot is the real league record (ADR 0008).
