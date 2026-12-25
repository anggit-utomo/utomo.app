# 0009 — Capacity Admission Gate, CSRF/Security Headers & Redis Infra

**Status:** Accepted  
**Date:** 2026-12-25  
**Context:** Phase 4 — Security Hardening, Multi-Member Tenancy, OIDC & Capacity (`F02`, `F03`, `I02`, `I03`)

## Context & Problem

Moving toward Founding 50 beta readiness requires closing four operational and security gaps:
1. State-changing `POST` routes currently rely on session cookies without an explicit CSRF token middleware or baseline security headers.
2. Provisioning accepts requests without a per-node headroom check (`P + B + W + M + H <= U`) or an operator pause gate (`DL-912`).
3. File-based cache (`marko/cache-file`) is single-node only and less suited for consistent rate limiting (`marko/ratelimiter`) and future multi-node control-plane scaling.
4. OIDC sign-in (GitHub & Google) must support safe account linking without enabling pre-hijacking via unverified emails.

## Decision

1. **CSRF & Security Headers Middleware (`I02`):** Enforce session-backed CSRF token validation (`X-CSRF-Token` header or `_csrf` body field) on all state-changing `POST` routes alongside baseline security headers (`X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, baseline `Content-Security-Policy`).
2. **Fail-Closed Admission Gate (`I03`, `DL-912`):** Introduce `app/capacity` evaluating `P + B + W + M + H <= U` per node (numeric defaults live in `config/capacity.php`, marked provisional because `../docs/` does not lock numeric node limits). Reject new provisioning fail-closed whenever headroom is exhausted, unknown, or `admission_paused` is enabled.
3. **Redis in Local & Target Control-Plane Infra:** Add `redis` (`utomo_redis`) to `docker-compose.yml` and configure `marko/cache-redis` for cache & `marko/ratelimiter` backing.
4. **OIDC Safe Account Linking (`F02`):** Implement `OidcProviderInterface` with env-gated GitHub & Google drivers, verifying `state` + `nonce`, and auto-linking to an existing password `Principal` **only** when both `email_verified_at !== null` in the control plane and `email_verified === true` from the provider.
5. **Logical Replication (`G04`) Deferred:** Keep `app/replication` out of Phase 4 so hardening, RBAC, OIDC, and capacity ship cleanly first (`DL-381` Free replica exclusion remains enforced in `StudioLimits` and `app/studio-insights`).

## Consequences

- Every state-changing `POST` endpoint gains explicit CSRF protection and negative Pest tests.
- Operator pause gate (`admission_paused`) and headroom check protect shared VPS nodes from overload without weakening isolation or audit safeguards.
- Local Docker stack gains `utomo_redis` (`127.0.0.1:6379`) alongside PostgreSQL, Mailpit, and RustFS.
- `app/replication` remains a separate post-Phase-4 phase.
