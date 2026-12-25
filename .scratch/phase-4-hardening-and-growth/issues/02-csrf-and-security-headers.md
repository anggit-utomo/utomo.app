# 02 — CSRF Token & Security Headers Middleware (`I02`)

**Labels:** `ready-for-agent`  
**Depends on:** None

## Goal
Enforce session-backed CSRF token validation on all state-changing `POST` routes and baseline security headers across responses.

## Scope
- CSRF middleware validating `X-CSRF-Token` header or `_csrf` body field on `POST` routes in `AuthController`, `DashboardController`, `StudioController`, `LifecycleController`.
- Security headers: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, baseline `Content-Security-Policy`.
- Share CSRF token cleanly with Inertia frontend.

## Acceptance Criteria
- `POST` without/invalid CSRF token returns `403`/`419`.
- Valid CSRF token succeeds normally.
- Security headers present on HTML and JSON responses.
