# 06 — Rate Limiting (`marko/ratelimiter`) Backed by Redis

**Labels:** `ready-for-agent`  
**Depends on:** `01`

## Goal
Protect auth, provisioning, and Studio SQL endpoints with Redis-backed rate limits (`marko/ratelimiter`).

## Scope
- Apply `#[RateLimit]` + `RateLimitMiddleware` on login/register, `POST /databases`, and `POST /databases/{id}/studio/sql/execute`.
- Return HTTP `429` with `Retry-After` when exceeded.

## Acceptance Criteria
- Exceeding threshold returns HTTP `429` without hitting downstream DB provisioning or tenant SQL execution.
- `ContainerBindingsTest` and existing route tests pass.
