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

### 2026-12-24 — Review fixes (Marko Query Builder best practices)
- Refactored `Founding50Allocator` to use Marko's `QueryBuilderFactoryInterface` (`select()`, `where()`, `whereExists()`, `lockForUpdate()`, `max()`, `insert()`, `updateReturning()` + `Sql::expr()`), passing `AllocationStatus` enums and `DateTimeImmutable` objects directly (raw SQL used strictly for PostgreSQL-specific `pg_advisory_xact_lock(?)` and `whereRaw('"benefit_expires_at" <= CURRENT_TIMESTAMP')`).
- Fixed critical cross-tenant activation bug by verifying `$allocation['tenant_id'] === $tenantId` in `startBenefitOnFirstVerifiedDatabase()` (throwing `Founding50Exception::tenantMismatch()`).
- Moved `assertMembership()` inside `TransactionInterface::transaction()` in both `claim()` and `startBenefitOnFirstVerifiedDatabase()` to eliminate TOCTOU window, and guarded `updateReturning()` with `where('status', '=', AllocationStatus::Reserved)`.
- Declared `"app/audit": "*"` in `app/billing/composer.json`, extracted `recordAudit()` helper, and documented `ADVISORY_LOCK_KEY` namespace (`50050`).
- Added `pdoQueryBuilderFactory()` (wrapping real `PgSqlQueryBuilder`) in `tests/Pest.php`, eliminated raw SQL setup queries in `BillingFounding50Test.php`, and added negative tests for duplicate claims across projects and cross-tenant benefit activation.
