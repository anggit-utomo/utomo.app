# Use Async `202 Accepted` Operation Intents with Scoped Idempotency

Mutating database provisioning requests return `202 Accepted` after atomically persisting a durable **Operation Intent** and an idempotency record scoped to `(tenant_id, principal_id, action, key_digest)` with a semantic payload fingerprint. Replaying the same key with a different fingerprint returns `409 Conflict` (`IDEMPOTENCY_CONFLICT`). Timeouts, crashes, or lost acknowledgements transition the intent to `OUTCOME_UNKNOWN` (`safe_to_redispatch: false`) and retain reservations until independent reconciliation confirms actual state.

## Consequences

- Blind retries are prohibited; callers poll `GET /api/v1/operations/{id}` for verified outcomes rather than assuming success or failure from transport errors.
- Replayed idempotency keys never bypass current server-side authorization checks.
