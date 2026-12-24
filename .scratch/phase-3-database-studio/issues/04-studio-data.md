# 04 — Scaffold `app/studio-data` (`H03`)

**Labels:** `ready-for-agent`  
**Depends on:** `01`, `02`

## Goal
Create `app/studio-data` module for bounded row browsing and safe mutations guarded by stable unique row identity.

## Scope
- Paginated row browsing with bounded projection, filter, sort, and tier-enforced row limit (`StudioLimits`).
- Verify primary key or non-nullable unique index before allowing `UPDATE`/`DELETE`.
- Tables without a verified stable unique row key return `readOnly: true` and reject mutation attempts loudly.
- Zero raw row values in `audit_events` or logs.

## Acceptance Criteria
- Table with PK allows `INSERT`/`UPDATE`/`DELETE` with exact key targeting.
- Table without PK/unique key rejects `UPDATE`/`DELETE` loudly.
- `ContainerBindingsTest` passes.
