# 05 — Real Evidence Gate Runbook & Smoke Checks (`RG-01..14`)

**Labels:** `ready-for-agent`  
**Depends on:** `01`, `02`, `03`

## Goal
Document and automate pre-launch verification checks before admitting Wave 1 of Founding 20.

## Acceptance Criteria
- `docs/runbooks/evidence-gate.md` covers: external `Activation` proof, revocation drill (0 surviving sessions), Brevo SMTP email delivery, CSRF/security headers live check, Redis rate limit `429` check, and `admission_paused` toggle test.
- Notes explicitly that R2 `pg_dump`/`pg_restore` live restore drill depends on the separate future backup-CLI phase.
