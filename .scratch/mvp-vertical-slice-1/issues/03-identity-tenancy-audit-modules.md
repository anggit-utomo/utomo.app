# 03 — `app/identity`, `app/tenancy`, and `app/audit` Modules

Status: ready-for-agent
Blocked by: 02

## Goal

Scaffold granular Marko modules `app/identity`, `app/tenancy`, and `app/audit` (`extra.marko.module: true`) with Pest v5.5.0 TDD tests.

## Acceptance Criteria

- Email + password (Argon2id) register/login with email verification sent via Mailpit SMTP.
- Immediate session revocation using `marko/session-database`.
- Signup auto-creates one personal `Tenant` + one default `Project`; last-owner deletion is rejected.
- `app/audit` writes append-only **Redacted Audit Events** using an allowlist and rejects forbidden keys (`password`, `sql`, `token`, `secret`, `rows`).
- Cross-tenant negative tests confirm Tenant A cannot read Tenant B resources or audit events.
