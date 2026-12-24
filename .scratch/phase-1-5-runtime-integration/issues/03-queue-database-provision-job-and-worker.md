# 03 — `marko/queue-database` Provision Job & Worker Dispatch

Status: resolved
Blocked by: none

## Goal

Implement `ProvisionDatabaseJob` (`Marko\Queue\JobInterface`) and dispatch it from `ProvisioningCoordinator::acceptProvisionRequest()` via `marko/queue-database` (`SKIP LOCKED`), so `202 Accepted` requests execute asynchronously in a queue worker.

## Acceptance Criteria

- Accepting a new (non-replayed) provision request pushes `ProvisionDatabaseJob` onto the database queue.
- Replayed idempotent requests do **not** push a duplicate job.
- Running the worker executes `executeProvisionIntent()` and transitions the database resource to `ready` (or `outcome_unknown` with `safe_to_redispatch = false` on ambiguous failure).

## Comments

### 2026-12-25 — Implemented & verified (`ProvisionDatabaseJob`)
- Added `app/provisioning/src/Job/ProvisionDatabaseJob.php` extending `Marko\Queue\Job` (`maxAttempts = 1` to prevent blind retries on ambiguous outcomes; container resolves `ProvisioningCoordinatorInterface` into `handle()`).
- Wired optional `?QueueInterface $queue = null` into `ProvisioningCoordinator` so fresh (non-replayed) requests push `ProvisionDatabaseJob` after transaction completion while idempotent replays never push duplicates.
- Verified serialization round-trip, single-push idempotency, and worker execution in `tests/Feature/ProvisionDatabaseJobTest.php`.
