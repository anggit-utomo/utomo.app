# 07 — Hybrid `Activation` Observer (`log_connections` + `pg_stat_activity`)

Status: ready-for-agent
Blocked by: 05

## Goal

Implement the hybrid **Activation** observer: ingest `log_connections = on` events from `tenant_plane_pg` (catching short connections) and query `pg_stat_activity` (active sessions), filtering out excluded internal/control/Studio/health-probe roles and `application_name` values.

## Acceptance Criteria

- Internal probes and Studio `application_name` never trigger `Activation`.
- Short-lived external authenticated PostgreSQL connection triggers `external_activation` `Outcome Evidence` exactly once per `(database_resource_id, generation)`.
- Raw SQL and passwords are never captured.
