# app/billing

Concurrency-safe **Founding 50** allocation module for `utomo.app`.

- 1 slot per verified **Principal** (hard cap of 50 slots via `pg_advisory_xact_lock` + DB `CHECK`/`UNIQUE` constraints).
- 6 free Pro months start **only** when the first verified usable **Database Resource** exists (`provision_verified` evidence + `ready` status).
- Transitions to `expired_grace` on expiry with **no automatic paid conversion or charges**.
