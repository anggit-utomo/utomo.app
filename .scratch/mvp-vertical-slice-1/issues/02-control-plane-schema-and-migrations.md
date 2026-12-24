# 02 — Control-Plane Schema & Migrations

Status: ready-for-agent
Blocked by: 01

## Goal

Create the `control_plane_pg` schema migrations for `principals`, `sessions` (`marko/session-database`), `tenants`, `memberships`, `projects`, `founding50_allocations`, `database_resources`, `credential_refs`, `idempotency_records`, `operation_intents`, `outcome_evidences`, and `audit_events`.

## Acceptance Criteria

- Migrations run cleanly forward on `control_plane_pg`.
- `memberships` prevents deleting the last `owner` of a `Tenant`.
- `founding50_allocations` enforces `slot_number` unique `1..50` and `principal_id` unique.
- `credential_refs` stores references/versions only (no plaintext password columns).
