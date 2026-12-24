# 05 — `app/provisioning` Core (`PA-D02-02` + Async `202` + `queue-database`)

Status: ready-for-agent
Blocked by: 03, 04

## Goal

Scaffold `app/provisioning` with `ProvisioningDriverInterface`, `SharedClusterPgsqlDriver` (`PA-D02-02`), durable `Operation Intent` (`202 Accepted`), scoped `IdempotencyRecord`, and `marko/queue-database` (`SKIP LOCKED`) job dispatch.

## Acceptance Criteria

- Same `Idempotency-Key` + same payload returns the same `Operation Intent`.
- Same `Idempotency-Key` + different payload returns `409 Conflict`.
- Ambiguous driver failure sets `outcome_unknown` and `safe_to_redispatch = false` without blind retry.
- Provisioned database revokes `PUBLIC` access and uses a dedicated least-privilege role.
