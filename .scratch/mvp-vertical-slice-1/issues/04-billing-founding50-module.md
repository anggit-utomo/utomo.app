# 04 — `app/billing` Module (Founding 50 Allocation)

Status: resolved
Blocked by: 03

## Goal

Scaffold `app/billing` implementing concurrency-safe **Founding 50** claims (1 per verified `Principal`, cap 50, 6 free Pro months starting only on the first verified usable `Database Resource`, no auto-paid conversion).

## Acceptance Criteria

- Rejects duplicate claims by the same `Principal` across new `Tenants` or `Projects`.
- Rejects claim #51 cleanly.
- Leaves `benefit_started_at` NULL until the first verified usable `Database Resource` exists.
- Never triggers automatic charges on expiry (`expired_grace`).

## Comments

### 2026-12-24 — Implemented & verified (`app/billing`)
- Scaffolded `app/billing/` (`App\Billing\`): `Entity\Founding50Allocation`, `Enum\AllocationStatus` (`reserved` | `active` | `expired_grace`), `Exception\Founding50Exception`, `Contract\Founding50AllocatorInterface`, `module.php` DI binding, and `Service\Founding50Allocator`.
- Serializes claims inside `TransactionInterface::transaction()` with PostgreSQL `pg_advisory_xact_lock(50050)`, enforces email verification & tenant membership, caps slots at 50 (`slotsExhausted()` on #51), leaves `benefit_started_at`/`benefit_expires_at` NULL until `startBenefitOnFirstVerifiedDatabase()` verifies a `ready` `database_resource` with `provision_verified` evidence, and transitions expired allocations to `expired_grace` via `expireDueBenefits()` with zero automatic charges.
- Writes redacted audit events (`founding50.claimed`, `founding50.benefit_started`, `founding50.expired_grace`) via `AuditLoggerInterface`.
- Added unit tests in `app/billing/tests/Unit/AllocationStatusTest.php` and real `control_plane_pg` feature tests in `tests/Feature/BillingFounding50Test.php` (shared `pdoConnectionAdapter()` moved to `tests/Pest.php`).
