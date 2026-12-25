# 07 — Alternating-Tenant Isolation Stress Test & Cross-Tenant Negative Suite (`I02`)

**Labels:** `ready-for-agent`  
**Depends on:** `02`, `03`, `04`, `05`, `06`

## Goal
Verify zero cross-tenant leakage under rapid alternating-tenant operations and across all Phase 2–4 endpoints.

## Scope
- Stress test alternating two tenants across `StudioConnectionManager` / `PgsqlSqlWorkspace` checking `current_user`, `search_path`, temp tables, and `statement_timeout` reset cleanly every call.
- Cross-tenant negative Pest tests for `tenant_invitations`, `lifecycle` (`suspend`/`resume`/`delete`), and `Studio` routes.

## Acceptance Criteria
- Zero leaked state across alternating tenants over 20+ sequential calls.
- All cross-tenant operations denied cleanly without leaking target existence.
- Full Pest suite + `discovery:cache` + `pnpm build` green.
