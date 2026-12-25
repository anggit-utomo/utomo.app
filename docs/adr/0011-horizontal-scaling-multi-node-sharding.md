# 0011 — Horizontal Scaling via Sharded Multi-Node Data Plane & Stateless Control Plane

**Status:** Accepted (Target Post-Phase-5)  
**Date:** 2026-12-25  
**Context:** Post-Phase-5 Horizontal Scaling & Multi-VPS Expansion (`PA-D02-02`, `I03`, `ADR 0010`)

## Context & Problem

Phase 5 launches lean on `1×` Oracle control-plane node (`2 OCPU / 12 GB RAM`) and `1×` data-plane PostgreSQL 16 VPS (`2 vCPU / 4 GB RAM / 60 GB`) capped at Founding 20 (`ADR 0010`). When allocated capacity approaches ~65–70% or additional regions are needed, the platform must scale horizontally by adding new VPS nodes without migrating existing tenant databases or introducing false HA claims.

## Decision

1. **Sharded Data Plane (`PA-D02-02` Multi-Node):**
   - Introduce `data_plane_nodes` (`id`, `region`, `host`, `port`, `usable_ram_mb`, `base_os_ram_mb`, `worker_ram_mb`, `mgmt_ram_mb`, `headroom_reserve_mb`, `per_db_ram_mb`, `admission_paused`, `status` [`active`|`draining`|`offline`], `credential_ref`).
   - Add `node_id` to `database_resources` (backfilled to `node-1`).
   - Introduce `NodeSelectorInterface` selecting an `active`, unpaused node with the largest positive headroom under `P + B + W + M + H <= U`; fail closed (`AdmissionDeniedException`) if no node qualifies.
   - Route `SharedClusterPgsqlDriver`, `StudioConnectionManager`, and `DatabaseLifecycleService` using the resource's persisted `node_id` and per-node credentials (`credential_ref`), never global single-node env vars.
2. **Stateless Control Plane Scaling:**
   - Additional RoadRunner app nodes share Control PG (`marko/session-database`, `marko/queue-database`), Redis (`marko/cache-redis` / rate limiter), and identical encryption/signing keys behind Caddy/load balancer.
   - Run `marko db:migrate` exactly once per deploy, never concurrently per container startup.
3. **Cross-Node Rebalancing (Optional):**
   - Drain source node (`admission_paused = true`), take encrypted logical backup (`pg_dump`), restore to target node as a **new `Generation`**, verify, flip routing, and revoke old-node sessions.
4. **Security & HA Boundaries:**
   - Admin and `utomo_studio_agent` ports (`5432`) stay restricted to Control Plane IPs (private VPC / WireGuard / firewall allowlist) with TLS (`sslmode=verify-full`) across public networks.
   - Each node holds unique admin and Studio Agent credentials.
   - Sharding increases capacity and reduces blast radius, but is **not** automatic HA/failover (real HA requires quorum + fencing).

## Consequences

- Adding VPS #2, #3, … requires only provisioning PG 16 + TLS + firewall and registering a row in `data_plane_nodes`.
- Existing tenant databases remain untouched during horizontal expansion.
- Trigger to execute Phase 6: `node-1` reaches ~65–70% allocated capacity, new region demand, or need for live R2 backup/restore drills.
