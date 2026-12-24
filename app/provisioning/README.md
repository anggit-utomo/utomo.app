# app/provisioning

Database provisioning module for `utomo.app` implementing `PA-D02-02` (database + dedicated least-privilege role per tenant on shared PostgreSQL 16) behind `ProvisioningDriverInterface`, durable **Operation Intents** (`202 Accepted`), scoped **IdempotencyRecords**, and `marko/queue` dispatch.

- Same `Idempotency-Key` + same payload replays the existing `Operation Intent`.
- Same `Idempotency-Key` + different payload fails with `409 Conflict`.
- Ambiguous driver failures transition to `outcome_unknown` with `safe_to_redispatch = false` (no blind retry).
- `SharedClusterPgsqlDriver` revokes `PUBLIC` access on both the database and `public` schema and verifies connectivity as the dedicated role.
