# 03 — Multi-Member Tenancy, Invitations & Scoped RBAC (`F03`)

**Labels:** `ready-for-agent`  
**Depends on:** None

## Goal
Expand `app/tenancy` with organization invitations, scoped RBAC (`owner` / `admin` / `member`), controlled ownership transfer, and last-owner orphan prevention.

## Scope
- Migration for `tenant_invitations` (SHA-256 `token_hash`, `expires_at`, `accepted_at`, `revoked_at`, `invited_email`, `role`).
- `inviteMember()`, `acceptInvitation()`, `updateMemberRole()`, `transferOwnership()`, keeping `Payer` strictly separate from ownership (`GLOSSARY.md`).
- Last-owner protection inside `TransactionInterface::transaction()`.
- `Redacted Audit Event` for every membership/invitation/ownership change (never log raw invitation tokens).

## Acceptance Criteria
- Expired, revoked, or replayed invitation tokens fail loudly.
- Removing/demoting the last `owner` fails loudly.
- Accepting an invitation never transfers `Payer` or Founding 50 benefit.
