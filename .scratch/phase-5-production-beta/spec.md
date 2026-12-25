# Phase 5 — Production Beta Deployment, Real Evidence & Founding 20 Gate (`I01`, `I04`, `I05`, `J01–J04`)

**Status:** Ready for Implementation  
**ADRs:** [0010-founding-20-cap-and-beta-infra.md](../../docs/adr/0010-founding-20-cap-and-beta-infra.md)  
**Historical Sources:** `../docs/stage_i/`, `../docs/stage_j/` (read-only; `DL-931` cap superseded by `ADR 0010`).

## Locked Decisions
- **Cohort cap:** **Founding 20** final (20 eligible Tenants, 6 free Pro months, max **120** subscription-months, no auto-conversion). Waves: **`5 → +5 → +10 = 20`**.
- **Control plane:** `1×` Oracle Cloud Always Free `VM.Standard.A1.Flex` (`2 OCPU / 12 GB RAM`) + **Caddy** (HTTPS + reverse proxy) + Control PG 16 + Redis + RoadRunner (`LOG_HANDLERS=stream`).
- **DNS:** **Cloudflare** domain/DNS management.
- **Data plane:** **`1×` VPS** (`2 vCPU / 4 GB RAM / 60 GB`) running Tenant PG 16 (`PA-D02-02`) — recommended for lean budget & no false HA claim (`D01`).
- **CI/CD:** GitHub Actions (`Pest`, `composer audit`, `pnpm build`, SSH deploy + rollback runbook) + interactive bash setup wizard for server/env/DNS/Caddy.
- **Existing owner credentials:** Brevo SMTP, Cloudflare R2, `ENCRYPTION_KEY`, `URL_SIGNING_KEY`, `BACKUP_ENCRYPTION_KEY`.
- **Deferred to separate future phase:** live `pg_dump`/`pg_restore` CLI & R2 config (`app/backup`), live OIDC HTTP/UI (`app/identity`), multi-node filtering (`app/capacity`), alert ACK/Telegram (`app/notifications`), logical replication (`app/replication`, `G04`).

## Ticket Breakdown
- `01` — Update `app/billing`, DB check constraint, UI copy, and tests from Founding `50` → **`20`** (`ADR 0010`).
- `02` — Add `docker-compose.prod.yml` and `Caddyfile` (HTTPS reverse proxy, `LOG_HANDLERS=stream`, stderr-only RoadRunner).
- `03` — Add `.github/workflows/ci-cd.yml` (Pest, `composer audit`, `pnpm build`, SSH deploy + rollback runbook).
- `04` — Add interactive bash setup wizard (`scripts/setup-prod.sh`) for Oracle/VPS/Cloudflare DNS/Caddy/secrets (never commit secrets).
- `05` — Real Evidence Gate checklist & smoke verification script (`RG-01..14`, external `Activation`, revocation drill, Brevo SMTP, alternating-tenant isolation).
- `06` — Staged Founding 20 rollout runbook (`5 → +5 → +10 = 20`), `admission_paused` trigger rules, feedback intake, and Go/Defer/Revise acceptance criteria.
