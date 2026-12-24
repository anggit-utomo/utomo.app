# 04 — `app/billing` Module (Founding 50 Allocation)

Status: ready-for-agent
Blocked by: 03

## Goal

Scaffold `app/billing` implementing concurrency-safe **Founding 50** claims (1 per verified `Principal`, cap 50, 6 free Pro months starting only on the first verified usable `Database Resource`, no auto-paid conversion).

## Acceptance Criteria

- Rejects duplicate claims by the same `Principal` across new `Tenants` or `Projects`.
- Rejects claim #51 cleanly.
- Leaves `benefit_started_at` NULL until the first verified usable `Database Resource` exists.
- Never triggers automatic charges on expiry (`expired_grace`).
