# 06 — Scaffold `app/studio-insights` (`H05`)

**Labels:** `ready-for-agent`  
**Depends on:** `01`

## Goal
Create `app/studio-insights` module for scoped database activity and truthful observability metrics.

## Scope
- Query `pg_stat_activity` strictly filtered by `datname = <tenant_db>` (no other tenant queries/sessions exposed).
- Database size, active connection count, backup verification status, and replication status (Pro/Founding 50 eligible only per `DL-381`; Free reports `unavailable_for_plan` / `absent`, never fake `0`).
- Truthful metric value wrapper explicitly distinguishing: `value` (including `0`) vs `absent` vs `stale` vs `denied` vs `unknown`.
- Observation never triggers mutating platform actions.

## Acceptance Criteria
- Cross-tenant sessions never appear in `pg_stat_activity` output.
- Permission denial yields `denied`, never `0`.
- Free tier never reports fake replication metrics (`DL-381`).
- `ContainerBindingsTest` passes.
