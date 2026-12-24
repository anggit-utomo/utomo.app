# 07 — Hybrid `Activation` Observer (`log_connections` + `pg_stat_activity`)

Status: resolved
Blocked by: 05

## Goal

Implement the hybrid **Activation** observer: ingest `log_connections = on` events from `tenant_plane_pg` (catching short connections) and query `pg_stat_activity` (active sessions), filtering out excluded internal/control/Studio/health-probe roles and `application_name` values.

## Acceptance Criteria

- Internal probes and Studio `application_name` never trigger `Activation`.
- Short-lived external authenticated PostgreSQL connection triggers `external_activation` `Outcome Evidence` exactly once per `(database_resource_id, generation)`.
- Raw SQL and passwords are never captured.

## Comments

### 2026-12-25 — Implemented & verified (`HybridActivationObserver`)
- Added `ActivationObserverInterface`, `HybridActivationObserver`, and `module.php` DI binding in `app/provisioning/` using Marko `QueryBuilderFactoryInterface`, `Sql::expr()`, `TransactionInterface`, `EvidenceType::ExternalActivation`, and `JsonEncoder::encode()`.
- Filters out excluded roles (`utomo_tenant_admin`, `utomo_control_probe`, `utomo_studio_agent`) and `application_name` values (`utomo-control-plane`, `utomo-health-probe`, `utomo-studio`).
- Parses PostgreSQL `log_connections = on` `connection authorized:` lines (never parsing SQL/statements or passwords) and supports `pg_stat_activity` polling.
- Enforces strictly one `external_activation` `outcome_evidences` row per `(database_resource_id, generation)` via `lockForUpdate()`, existence check, guarded `whereNull('activated_at')` update, and partial unique index `23505` handling.
- Added unit tests in `app/provisioning/tests/Unit/HybridActivationObserverTest.php` and real dual-PG feature tests in `tests/Feature/HybridActivationObserverTest.php`.
