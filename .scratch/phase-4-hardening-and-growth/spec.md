# Phase 4 — Security Hardening, Multi-Member Tenancy, OIDC, Redis & Capacity (`F02`, `F03`, `I02`, `I03`)

**Status:** Ready for Ticket-by-Ticket Implementation  
**ADRs:** [0009-capacity-admission-and-csrf-boundaries.md](../../docs/adr/0009-capacity-admission-and-csrf-boundaries.md)  
**Historical Sources:** `../docs/stage_i/{SECURITY_ISOLATION_TESTING_v0.1.0,PERFORMANCE_CAPACITY_TESTING_v0.1.0,BETA_PREPARATION_CLOSURE_v0.1.0,I02_APPROVAL_RECORD_v0.1.0,I03_APPROVAL_RECORD_v0.1.0,I05_APPROVAL_RECORD_v0.1.0}.md`, `../docs/project_files/PaaS - PostgreSQL/{AUTHENTICATION_AUTHORIZATION,ORGANIZATION_PROJECT_MANAGEMENT}.md`

## Source-of-Truth Notes (`../docs/`)

- **Locked policy:**
  - Non-compensatory safeguards never yield to tier, retry, outage, or emergency (`PD-I02-12`, `PD-I02-15`).
  - Independent admission-pause gate whenever headroom/isolation is uncertain (`DL-912`).
  - `Payer` is strictly separate from membership and ownership (`GLOSSARY.md`).
  - `Free` excludes read replicas (`DL-381`).
  - **Logical replication (`G04`) deferred** past Phase 4 to keep hardening focused.
- **Explicitly NOT locked in `../docs/` (provisional configurable defaults in `config/capacity.php`):**
  - Exact numeric RAM/storage/connection allocations for `P, B, W, M, H, U` per node.

## Ticket Breakdown
- `01` — Add `utomo_redis` to `docker-compose.yml`, `.env.example`, and wire `marko/cache-redis`.
- `02` — CSRF Token Middleware + Security Headers Middleware in `app/ui` + negative Pest tests.
- `03` — Multi-member `app/tenancy`: `tenant_invitations` (SHA-256 hash token, expiry, single-use), `owner`/`admin`/`member` RBAC, controlled ownership transfer, orphan prevention.
- `04` — OIDC in `app/identity`: `OidcProviderInterface` + env-gated GitHub & Google drivers, `state`/`nonce` validation, dual-verified safe account linking.
- `05` — Scaffold `app/capacity`: `P + B + W + M + H <= U` per-node accounting, `config/capacity.php`, `admission_paused` pause gate (`DL-912`), fail-closed provisioning hook.
- `06` — Rate Limiting (`marko/ratelimiter`) backed by Redis on auth, provisioning, and Studio SQL routes.
- `07` — Alternating-tenant isolation stress test (`StudioConnectionManager` / `PgsqlSqlWorkspace`) + cross-tenant negative test suite (`invitations`, `lifecycle`, `studio`).
