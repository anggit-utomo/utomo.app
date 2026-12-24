# 01 — `app/lifecycle` Module (Suspend, Resume, Verified Delete & Reclamation)

Status: resolved
Blocked by: none

## Goal

Scaffold `app/lifecycle` (`App\Lifecycle\`) with desired vs. effective state tracking, `suspend()` (disables login + terminates active sessions), `resume()` (re-enables login), and `delete()` with durable `Operation Intent`, verified `0` active sessions, `DROP DATABASE` / `DROP ROLE`, and verified absence in `pg_database` / `pg_roles` (`reclamation_verified`).

## Acceptance Criteria

- `suspend()` blocks tenant role login and terminates live connections on `tenant_plane_pg`; `database_resources.status = 'suspended'`.
- `resume()` restores login only from `suspended` state (never from `deleted`).
- `delete()` verifies `0` active sessions, drops DB & role, confirms absence in PostgreSQL catalogs, sets `status = 'deleted'`, and records `reclamation_verified` outcome evidence + redacted audit event.
- Old `db_name` / `role_name` / `generation` are never reused.

## Comments

### 2026-12-25 — Implemented & verified (`app/lifecycle` + real `tenant_plane_pg` reclamation)
- Extended `ProvisioningDriverInterface` & `SharedClusterPgsqlDriver` with `setLoginEnabled()` (`ALTER ROLE ... WITH LOGIN|NOLOGIN`) and `resourceExistsInCatalog()` (`pg_database` + `pg_roles`).
- Scaffolded `app/lifecycle/` (`App\Lifecycle\`, `extra.marko.module: true`, `module.php` binding `DatabaseLifecycleServiceInterface => DatabaseLifecycleService`).
- Verified `suspend()`, `resume()`, and `delete()` with live sessions, catalog absence checks, `reclamation_verified` evidence, invalid `deleted -> ready` rejection, and redacted audit events in `tests/Feature/DatabaseLifecycleTest.php`.
