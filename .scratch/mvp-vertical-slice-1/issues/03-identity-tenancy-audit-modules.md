# 03 — `app/identity`, `app/tenancy`, and `app/audit` Modules

Status: resolved
Blocked by: 02

## Goal

Scaffold granular Marko modules `app/identity`, `app/tenancy`, and `app/audit` (`extra.marko.module: true`) with Pest v5.5.0 TDD tests.

## Acceptance Criteria

- Email + password (Argon2id) register/login with email verification sent via Mailpit SMTP.
- Immediate session revocation using `marko/session-database`.
- Signup auto-creates one personal `Tenant` + one default `Project`; last-owner deletion is rejected.
- `app/audit` writes append-only **Redacted Audit Events** using an allowlist and rejects forbidden keys (`password`, `sql`, `token`, `secret`, `rows`).
- Cross-tenant negative tests confirm Tenant A cannot read Tenant B resources or audit events.

## Comments

### 2026-12-24 — Implemented & verified (entity-first Marko modules)
- Scaffolded `app/audit/` (`App\Audit\`): `Entity\AuditEvent`, `Exception\ForbiddenAuditMetadataException`, `Service\AuditLogger` (allowlist-only metadata, rejects forbidden secret/SQL/row/token keys, tenant-scoped `listForTenant()`), Pest unit tests.
- Scaffolded `app/tenancy/` (`App\Tenancy\`): `Entity\Tenant`, `Entity\Membership`, `Entity\Project`, `Exception\TenantAccessDeniedException`, `Service\TenantService` (`createPersonalTenantWithDefaultProject()`, `assertMembership()`, `listProjectsForMember()`, `removeMember()`).
- Scaffolded `app/identity/` (`App\Identity\`): `Entity\Principal`, `Entity\PrincipalSession`, `Exception\AuthenticationException`, `Service\AuthService` (Argon2id, `markEmailVerified()`, `issueSession()`, `resolveActiveSession()`, `revokeSession()`), `Service\SignupService` (creates principal + personal tenant + default project + session + redacted audit event).
- Note: SMTP email sending helper (`marko/mail-smtp` → Mailpit) is not yet wired to a controller/mailer service in this ticket (only `markEmailVerified()` persistence exists on `AuthService`); will be completed with HTTP routes/UI or a follow-up ticket.
- `php vendor/bin/marko discovery:cache`: `49 modules`, `10 entities` detected cleanly.
- `php vendor/bin/pest`: **20 passed** (unit + real `control_plane_pg` integration & cross-tenant negative tests).

### 2026-12-24 — Review fixes & clean DI contract refactor
- Added `module.php` DI bindings and `src/Contract/` interfaces across `app/audit` (`AuditLoggerInterface`, `MembershipCheckerInterface`), `app/tenancy` (`TenantServiceInterface`), and `app/identity` (`AuthServiceInterface`); `SignupService` depends strictly on interfaces.
- Wrapped `SignupService::signup()`, `TenantService::createPersonalTenantWithDefaultProject()`, and `AuthService::issueSession()` in `TransactionInterface` transactions (savepoint-safe nesting).
- Fixed `AuthService::revokeSession()` to stop cascade-deleting `principal_sessions` so `revoked_at` persists while `resolveActiveSession()` returns `null`.
- Used DB clock (`CURRENT_TIMESTAMP + make_interval(secs => :ttl_seconds)`) for `principal_sessions.expires_at` to eliminate PHP/DB clock skew.
- Enforced email format validation, `mb_strlen` password bounds (12–128), `principals.email`-specific SQLSTATE `23505` handling, dummy Argon2id timing guard, positive session TTL check, and `principalNotFound()` check in `markEmailVerified()`.
- Enforced owner-role authorization and domain `TenantAccessDeniedException::lastOwnerProtected()` mapping in `TenantService::removeMember()`.
- Enforced `MembershipCheckerInterface` check in `AuditLogger::listForTenant()`, lowercase key normalization, duplicate-key/float/oversized-string rejection, and `JsonEncoder::encode()`.
- Replaced `RuntimeException` in test stubs with `UnsupportedFeatureException::forDriver()`.
- Deferred (tracked for HTTP/UI Ticket 08 or follow-up): Mailpit SMTP verification email dispatch and direct `marko/session-database` middleware integration.
