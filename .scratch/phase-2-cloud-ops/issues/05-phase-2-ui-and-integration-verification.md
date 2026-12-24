# 05 — Phase 2 Integration Verification & Truthful Status Badges

Status: ready-for-agent
Blocked by: 01, 02, 03, 04

## Goal

Add truthful UI status badges for `suspended`, `deleted`, `backup_verified`, and `restore_verified`, and run the full end-to-end Phase 2 integration test suite across dual PostgreSQL 16 (`5433` + `5434`), RustFS (`9002`), and Mailpit (`1025`/`8025`).

## Acceptance Criteria

- Full Pest suite passes with zero risky tests or warnings.
- `discovery:cache` and `pnpm build` succeed cleanly.
- `docs/SHA256SUMS` remains untouched (`SHA256SUMS_OK=0`).
