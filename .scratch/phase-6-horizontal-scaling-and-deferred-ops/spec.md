# Phase 6 — Horizontal Scaling (Multi-Node VPS) & Deferred Ops Backlog

**Status:** Planned (Trigger: `node-1` at ~65–70% capacity, new region demand, or post-Phase-5)  
**ADRs:** [0011-horizontal-scaling-multi-node-sharding.md](../../docs/adr/0011-horizontal-scaling-multi-node-sharding.md)

## Scope

### A. Horizontal Scaling (Add New VPS Nodes)
1. Migration: `data_plane_nodes` table + `database_resources.node_id` (backfilled to `node-1`).
2. `NodeSelectorInterface` + headroom-based placement (`P + B + W + M + H <= U`, `active`, `admission_paused = false`, fail-closed).
3. Update `NodeCapacityAdmissionGate` to filter `database_resources` by `node_id` using per-node budgets from `data_plane_nodes`.
4. Dynamic per-node connection resolution in `SharedClusterPgsqlDriver`, `StudioConnectionManager`, and `DatabaseLifecycleService` (per-node `credential_ref`, TLS `verify-full`, firewall allowlist).
5. Control-plane horizontal scale runbook (multiple stateless RoadRunner nodes behind Caddy sharing Control PG + Redis, single-run migrations).
6. Optional `Generation`-safe cross-node rebalancing runbook (`draining` → backup → restore as new `Generation` → verify → revoke old sessions).

### B. Deferred Ops & Product Backlog (from Phases 2–4)
1. **`app/backup`:** Live `pg_dump` / `pg_restore` CLI runner & Cloudflare R2 / RustFS config + isolated restore drill.
2. **`app/identity`:** Live OIDC HTTP redirect/callback routes, GitHub/Google token exchange, and enable UI buttons when configured.
3. **`app/notifications`:** Alert delivery persistence/ACK table & extra channels (Telegram/webhook).
4. **`app/replication` (`G04`):** `RA-D04-03` logical read replicas (Pro-only; `DL-381` Free exclusion remains enforced).
