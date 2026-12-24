# 0008 — Studio Agent Connection Model (`utomo_studio_agent` + `NOINHERIT` + `SET ROLE`)

**Status:** Accepted  
**Date:** 2026-12-25  
**Context:** Phase 3 — Database Studio (`H01–H05`)

## Context & Problem

In `utomo.app`, tenant database passwords generated during provisioning or rotation are **revealed once** (`revealOnce: true`) and never persisted in plaintext for replay by the control plane (`SharedClusterPgsqlDriver`, ADR `0002`).

When a developer opens **Database Studio** (`/databases/{id}/studio`), the control plane must connect to the tenant's PostgreSQL database without:
1. Using the cluster superuser (`utomo_tenant_admin`) at runtime.
2. Forcing users to re-enter or rotate their application's live DB password just to browse tables or run a query.
3. Triggering false **Activation** (`Activation` requires an external authenticated PostgreSQL connection, ADR `0006`).
4. Leaking session/role/search_path state across alternating tenants inside long-lived RoadRunner workers.

## Alternatives Considered

| Option | Risks | Outcome |
|---|---|---|
| **A. Dedicated non-superuser `utomo_studio_agent` + `NOINHERIT` + explicit `SET ROLE <tenant_role>`** | High-value service credential (mitigated by per-DB scoped grants, `NOINHERIT`, and revocation on suspend/delete); requires strict per-request tenant/generation verification and fresh/reset connections to prevent RoadRunner worker leakage. | **Chosen** |
| **B. Prompt user for tenant DB password per Studio session** | Because passwords are reveal-once, users who lost them must rotate live app credentials just to open Studio; risk of credentials sitting in browser memory/autocomplete or proxy logs; harder to enforce `application_name=utomo-studio`. | Rejected for default UX |
| **C. Direct connection using `utomo_tenant_admin` (superuser)** | Fatal blast radius: any bug or SQL injection compromises all tenants, `pg_authid`, and cluster extensions. Violates `PA-D02-02` isolation and least-privilege principles. | Rejected |

## Decision

1. **Dedicated non-superuser role:** Provision and use `utomo_studio_agent` with:
   `LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT`.
2. **Explicit per-request role assumption:** For each Studio operation, after verifying inside the control-plane boundary that:
   - the authenticated `Principal` belongs to the owning `Tenant`,
   - the `Database Resource` status is `ready`, and
   - the requested `generation` matches the current `generation`,
   open a scoped tenant connection with `application_name=utomo-studio` and execute `SET ROLE <tenant_role>`.
3. **Activation exclusion:** Because `HybridActivationObserver` already excludes role `utomo_studio_agent` and `application_name=utomo-studio`, Studio activity can never count as `Activation`.
4. **No cross-request state leakage:** Do not share mutated tenant PDO sessions across requests in RoadRunner workers. Close or `DISCARD ALL` / `RESET ROLE` after every operation (using `try`/`finally`).
5. **Lifecycle grant coupling:** Grant `CONNECT` + role membership (`NOINHERIT`) to `utomo_studio_agent` on `provision`, and revoke it on `suspend` or `delete`. Provide an idempotent helper for pre-Phase-3 dev databases.
6. **Non-compensatory safeguards:** Regardless of subscription tier (`Free`, `Pro`, `Founding 50`), Studio never grants superuser/OS/filesystem/cross-tenant access and never writes raw SQL, literals, parameters, or customer rows to `audit_events` or application logs.

## Consequences

- Smooth developer UX without forcing password rotation to use Database Studio.
- Cluster superuser (`utomo_tenant_admin`) stays strictly isolated to provisioning, rotation/revocation, and verified reclamation.
- Studio access automatically respects `suspend`/`delete` lifecycle transitions both at the control plane and PostgreSQL grant level.
- Future phases must run RoadRunner alternating-tenant isolation stress tests (Phase 4 / `I02`) against `utomo_studio_agent` before public beta launch.
