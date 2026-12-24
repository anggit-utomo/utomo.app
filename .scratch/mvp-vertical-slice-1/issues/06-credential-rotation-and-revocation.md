# 06 — One-Time Credential Reveal & Active-Session Revocation Proof

Status: resolved
Blocked by: 05

## Goal

Implement one-time credential reveal, rotation, and revocation with `ALTER ROLE` + `pg_terminate_backend()` and verified `0` active sessions before reporting `revocation_verified`.

## Acceptance Criteria

- Password is returned once on creation/rotation and never persisted in plaintext or logs.
- Revocation/rotation terminates an active real connection on `tenant_plane_pg`.
- `revocation_verified_at` is set only after `countActiveSessions() === 0`.

## Comments

### 2026-12-25 — Implemented & verified (`CredentialLifecycleService` + real `tenant_plane_pg` tests)
- Extended `ProvisioningDriverInterface` and `SharedClusterPgsqlDriver` with `rotatePassword()`, `terminateActiveSessions()`, and `countActiveSessions()` (`ALTER ROLE` + `pg_terminate_backend()` + `pg_stat_activity`).
- Added `CredentialLifecycleServiceInterface`, `CredentialLifecycleService`, and `module.php` DI binding using Marko `QueryBuilderFactoryInterface`, `Sql::expr()`, `TransactionInterface`, and `JsonEncoder::encode()`.
- Sets `revocation_verified_at` and records `outcome_evidences` (`revocation_verified`) **only** when `countActiveSessions() === 0`; returns rotated passwords once with zero plaintext persisted in `credential_refs` or `audit_events`.
- Verified in `tests/Feature/CredentialRotationRevocationTest.php` against real `tenant_plane_pg` (`5434`) including live session termination, invalidation of old passwords, negative test when `countActiveSessions() === 1`, and audit redaction check.
