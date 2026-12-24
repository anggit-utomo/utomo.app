# 01 — Studio Agent Connection Model (`ADR 0008`), `config/studio.php` & `StudioLimits`

**Labels:** `ready-for-agent`  
**Depends on:** None

## Goal
Implement the shared runtime foundation for all 5 Studio modules following [ADR 0008](../../../docs/adr/0008-studio-agent-connection-model.md).

## Scope
- Provision `utomo_studio_agent` role (`LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT`) via `SharedClusterPgsqlDriver` / idempotent helper for pre-Phase-3 dev databases.
- Add grant/revoke helpers (`grantStudioAgent`, `revokeStudioAgent`) called on `provision`, `suspend`, and `delete`.
- Add `config/studio.php` with provisional configurable beta limits (`free`: `5s` timeout / `100` rows / `replicationInsights: false`; `pro` & `founding_50`: `15s` timeout / `1000` rows / `replicationInsights: true` — explicitly noting `../docs/` locks `DL-381` Free replica exclusion, NOT exact numeric timeout/row caps).
- Add `StudioLimits` value object and `StudioConnectionManagerInterface` (binds in `module.php`), verifying `tenant_id`, `status === ready`, and `generation` before opening a connection with `application_name=utomo-studio` and `SET ROLE <tenant_role>`, resetting/closing in `try`/`finally`.

## Acceptance Criteria
- Studio connection fails closed when DB is `suspended`, `deleted`, wrong `tenant_id`, or stale `generation`.
- `utomo_studio_agent` has `NOINHERIT` and never triggers `Activation` (`HybridActivationObserver`).
- Zero superuser (`utomo_tenant_admin`) connections during Studio runtime operations.
- Passing Pest unit + real PG16 integration tests.
