# 02 — Control-Plane Schema & Migrations

Status: resolved
Blocked by: 01

## Goal

Create the `control_plane_pg` schema migrations for `principals`, `sessions` (`marko/session-database`), `tenants`, `memberships`, `projects`, `founding50_allocations`, `database_resources`, `credential_refs`, `idempotency_records`, `operation_intents`, `outcome_evidences`, and `audit_events`.

## Acceptance Criteria

- Migrations run cleanly forward on `control_plane_pg`.
- `memberships` prevents deleting the last `owner` of a `Tenant`.
- `founding50_allocations` enforces `slot_number` unique `1..50` and `principal_id` unique.
- `credential_refs` stores references/versions only (no plaintext password columns).

## Comments

### 2026-12-24 — Implemented & verified
- Added `config/database.php` targeting `CONTROL_DB_*` (`127.0.0.1:5433`, `utomo_control`).
- Generated & applied built-in Marko schema migrations (`personal_access_tokens`, `failed_jobs`, `jobs` with `jobs_queue_available_at_index`, and `sessions` owned by `marko/session-database`).
- Added `database/migrations/20261224163100_create_control_plane_schema.php` creating `principals`, `principal_sessions`, `tenants`, `memberships` (with `prevent_last_owner_removal` trigger blocking `DELETE` and `UPDATE OF role`), `projects`, `founding50_allocations`, `database_resources`, `credential_refs`, `operation_intents`, `idempotency_records`, `outcome_evidences` (unique partial index for `external_activation` per `(database_resource_id, generation)`), and `audit_events`.
- `php vendor/bin/marko db:status`: `Schema: 5 applied, 0 pending`.
- `php vendor/bin/pest tests/Feature/ControlPlaneSchemaTest.php`: **5 passed (52 assertions)** in `0.28s`.
