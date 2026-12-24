# 05 — `app/provisioning` Core (`PA-D02-02` + Async `202` + `queue-database`)

Status: resolved
Blocked by: 03, 04

## Goal

Scaffold `app/provisioning` with `ProvisioningDriverInterface`, `SharedClusterPgsqlDriver` (`PA-D02-02`), durable `Operation Intent` (`202 Accepted`), scoped `IdempotencyRecord`, and `marko/queue-database` (`SKIP LOCKED`) job dispatch.

## Acceptance Criteria

- Same `Idempotency-Key` + same payload returns the same `Operation Intent`.
- Same `Idempotency-Key` + different payload returns `409 Conflict`.
- Ambiguous driver failure sets `outcome_unknown` and `safe_to_redispatch = false` without blind retry.
- Provisioned database revokes `PUBLIC` access and uses a dedicated least-privilege role.

## Comments

### 2026-12-25 — Implemented & verified (`app/provisioning`, Query Builder first)
- Scaffolded `app/provisioning/` (`App\Provisioning\`, `extra.marko.module: true`, declaring `app/audit` and `marko/queue` in `composer.json`) with `module.php` DI bindings for `ProvisioningCoordinatorInterface` and `ProvisioningDriverInterface`.
- Entities: `DatabaseResource`, `CredentialRef`, `OperationIntent`, `IdempotencyRecord`, `OutcomeEvidence`.
- BackedEnums: `DatabaseResourceStatus`, `OperationIntentStatus`, `EvidenceType`.
- `ProvisioningCoordinator` uses Marko `QueryBuilderFactoryInterface` + `Sql::expr()` + `TransactionInterface` (membership/project check inside transaction, `lockForUpdate()` on idempotency & intent rows, `BackedEnum` bindings, `JsonEncoder::encode()` for `summary_json`).
- `SharedClusterPgsqlDriver` (`PA-D02-02`) creates a dedicated least-privilege role (`NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS`) and database on `tenant_plane_pg`, revokes `PUBLIC` access on both database and `public` schema, and verifies role connectivity.
- Ambiguous driver failure records `outcome_unknown` + `safe_to_redispatch = false` and `database_resources.status = 'unknown'`, blocking blind redispatch.
- Note: `marko/queue-database` worker `JobInterface` wrapper wiring is deferred to the HTTP/worker route integration (Ticket 08 or follow-up).
- Added unit tests in `app/provisioning/tests/Unit/ProvisioningEnumsTest.php` and real dual-PG feature tests (`control_plane_pg` `5433` + `tenant_plane_pg` `5434`) in `tests/Feature/ProvisioningAndIdempotencyTest.php`.
