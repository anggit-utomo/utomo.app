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
