# 01 — Update Cohort Cap from Founding 50 to Founding 20 (`ADR 0010`)

**Labels:** `ready-for-agent`  
**Depends on:** None

## Goal
Update `app/billing`, PostgreSQL schema constraint, UI copy, and tests to enforce the final **Founding 20** cap (max `20` slots, `120` subscription-months, 6 free Pro months, no auto-conversion).

## Acceptance Criteria
- DB migration updates `founding50_allocations` slot check constraint from `BETWEEN 1 AND 50` to `BETWEEN 1 AND 20`.
- `Founding50Allocator` rejects slot 21 cleanly with domain exception.
- UI badges/copy reflect `Founding 20` (no hardcoded `50` remaining).
- `BillingFounding50Test` (updated for 20-slot cap) and `ContainerBindingsTest` pass.
