# 03 — Scaffold `app/studio-schema` (`H02`)

**Labels:** `ready-for-agent`  
**Depends on:** `01`, `02`

## Goal
Create `app/studio-schema` module for structured DDL with dependency/impact preview and restrictive defaults.

## Scope
- Preview referencing foreign keys, views, and dependent objects before destructive/altering DDL (`DROP`, `ALTER COLUMN`, `DROP CONSTRAINT`).
- Default to `RESTRICT`; never silently emit `CASCADE`.
- Defer/block automatic execution when dependency scope is unknown or cascading until explicitly confirmed.
- Record `Redacted Audit Event` (action, target type/id, generation, outcome — zero raw SQL/literals).

## Acceptance Criteria
- Impact preview detects FK/view dependencies on real PG16.
- Cascading change is blocked by default.
- `ContainerBindingsTest` passes.
