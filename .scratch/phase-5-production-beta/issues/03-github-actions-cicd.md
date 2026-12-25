# 03 — GitHub Actions CI/CD & Rollback Runbook

**Labels:** `ready-for-agent`  
**Depends on:** `02`

## Goal
Automate tests, security audits, frontend build, and SSH deployment to the Oracle control plane with a documented rollback runbook.

## Acceptance Criteria
- `.github/workflows/ci-cd.yml` runs `composer audit`, Pest test suite (with PG 16 + Redis service containers), and `pnpm build`.
- Deploy job (manual/tag or `main` push, env-secret gated) deploys via SSH and runs `marko db:migrate` + `marko discovery:cache` + container reload.
- `docs/runbooks/deploy-and-rollback.md` documents zero-downtime deploy steps and rollback procedure.
