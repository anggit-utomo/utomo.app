# 03 — `marko/queue-database` Provision Job & Worker Dispatch

Status: ready-for-agent
Blocked by: none

## Goal

Implement `ProvisionDatabaseJob` (`Marko\Queue\JobInterface`) and dispatch it from `ProvisioningCoordinator::acceptProvisionRequest()` via `marko/queue-database` (`SKIP LOCKED`), so `202 Accepted` requests execute asynchronously in a queue worker.

## Acceptance Criteria

- Accepting a new (non-replayed) provision request pushes `ProvisionDatabaseJob` onto the database queue.
- Replayed idempotent requests do **not** push a duplicate job.
- Running the worker executes `executeProvisionIntent()` and transitions the database resource to `ready` (or `outcome_unknown` with `safe_to_redispatch = false` on ambiguous failure).
