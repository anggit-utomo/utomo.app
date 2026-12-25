# 0010 — Founding 20 Cohort Cap & Single-Node Beta Topology

**Status:** Accepted  
**Date:** 2026-12-25  
**Context:** Phase 5 — Production Beta Deployment, Real Evidence & Founding 20 Launch Gate (`I01`, `I04`, `I05`, `J01–J04`)  
**Supersedes (cap only):** Historical `DL-931` (`50` participants / `300` sub-months) in read-only `../docs/stage_j/J01_APPROVAL_RECORD_v0.1.0.md` (never edited to preserve `SHA256SUMS`).

## Context & Problem

1. Oracle Cloud Always Free Ampere A1 (`VM.Standard.A1.Flex`) limits were reduced on August 18, 2026 to **2 OCPUs / 12 GB RAM total across a tenancy** (no longer 4 OCPUs / 24 GB RAM), and the budget for initial beta hosting is constrained.
2. Two small data-plane VPS nodes alone do not provide safe automatic failover/HA without quorum and fencing (`D01`).
3. Admitting 50 promotional Tenants on a constrained initial footprint increases support, recovery, and cash burden beyond what a lean beta can safely absorb.

## Decision

1. **Final Cohort Cap — Founding 20:** Reduce the promotional beta cohort permanently from **50** to **20** eligible **Tenants** (no remaining 30 slots). Preserve all other Founding cohort invariants: **6 free Pro months** (maximum **120 subscription-months total**), **no automatic paid conversion**, and strict **Admission Gate** priority (`DL-936`).
2. **Staged Rollout Waves:** Admit Founding 20 in waves **`5 → +5 → +10 = 20`**, pausing via `admission_paused` on any anomaly.
3. **Production Beta Topology:**
   - **Control plane:** `1×` Oracle Cloud Always Free `VM.Standard.A1.Flex` (`2 OCPU / 12 GB RAM`) running `utomo.app` (RoadRunner, `LOG_HANDLERS=stream`), Control PostgreSQL 16, Redis, and **Caddy** (HTTPS + reverse proxy).
   - **Domain / DNS:** **Cloudflare** for DNS management.
   - **Data plane:** **`1×` VPS** (`2 vCPU / 4 GB RAM / 60 GB`) running Tenant PostgreSQL 16 (`PA-D02-02`, `log_connections=on`, `log_statement=none`) until `app/capacity` signals safe headroom exhaustion (at which point a second node is added alongside multi-node capacity filtering).
4. **CI/CD & Secrets:** GitHub Actions runs Pest, `composer audit`, and `pnpm build`, deploying via SSH with a rollback runbook. An interactive setup wizard configures `.env`, DNS, and Caddy without committing secrets (owner already holds Brevo SMTP, Cloudflare R2, `ENCRYPTION_KEY`, `URL_SIGNING_KEY`, and `BACKUP_ENCRYPTION_KEY`).
5. **Backlog Deferred to Separate Phase:** Live `pg_dump`/`pg_restore` CLI runner & R2 wiring (`app/backup`), live OIDC HTTP/UI exchange (`app/identity`), multi-node filtering (`app/capacity`), alert ACK/Telegram (`app/notifications`), and logical replication (`app/replication`, `G04`) remain in a separate future phase.

## Consequences

- Data-plane hosting cost is halved while maintaining physical control-plane / data-plane separation.
- Maximum promotional cash burden drops from `300` to `120` free Pro subscription-months.
- `app/billing` constraint/logic and UI copy will be updated from `50` to `20` in Phase 5 Ticket `01`.
- Historical archive `../docs/` remains untouched (`SHA256SUMS` intact).
