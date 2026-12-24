# 06 — One-Time Credential Reveal & Active-Session Revocation Proof

Status: ready-for-agent
Blocked by: 05

## Goal

Implement one-time credential reveal, rotation, and revocation with `ALTER ROLE` + `pg_terminate_backend()` and verified `0` active sessions before reporting `revocation_verified`.

## Acceptance Criteria

- Password is returned once on creation/rotation and never persisted in plaintext or logs.
- Revocation/rotation terminates an active real connection on `tenant_plane_pg`.
- `revocation_verified_at` is set only after `countActiveSessions() === 0`.
