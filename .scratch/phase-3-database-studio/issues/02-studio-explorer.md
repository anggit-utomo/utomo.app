# 02 — Scaffold `app/studio-explorer` (`H01`)

**Labels:** `ready-for-agent`  
**Depends on:** `01`

## Goal
Create `app/studio-explorer` Composer module for strictly scoped PostgreSQL metadata discovery.

## Scope
- Interfaces under `app/studio-explorer/src/Contract/` bound in `module.php`.
- Discover schemas (excluding internal system catalogs unless requested safely), tables, views, columns, indexes, and constraints for the authenticated tenant's active database only.
- Record `Redacted Audit Event` for metadata access errors/denials without leaking other tenant existence.

## Acceptance Criteria
- Cannot enumerate databases/roles/objects outside the active `Database Resource`.
- Cross-tenant negative test proves isolation.
- `ContainerBindingsTest` passes.
