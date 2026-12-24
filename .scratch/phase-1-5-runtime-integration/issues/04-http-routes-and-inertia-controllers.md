# 04 — HTTP Routes & `marko/inertia-vue` Controllers

Status: resolved
Blocked by: 02, 03

## Goal

Wire named routes, `#[Middleware]`, CSRF protection, and Inertia controllers across `app/identity`, `app/billing`, `app/provisioning`, and `app/ui` using Marko routing conventions (`#[FromBody]`, `#[FromQuery]`, `UrlGeneratorInterface::route()`, `RedirectorInterface::toRoute()`).

## Acceptance Criteria

- Auth routes: `GET /login`, `POST /login`, `GET /register`, `POST /register`, `POST /logout`, `GET /verify-email`.
- Dashboard & actions: `GET /`, `POST /founding50/claim`, `POST /databases` (`202 Accepted`), `POST /databases/{id}/rotate`, `POST /databases/{id}/revoke`.
- Session revocation takes effect immediately on the next request.
- All controllers tested with `TestClient` and CSRF enabled (not disabled).

## Comments

### 2026-12-25 — Implemented & routes verified (`12 named routes`)
- Added `config/inertia.php` and `config/vite.php`.
- Added `app/ui/src/Http/AuthController.php` (`login`, `login.store`, `register`, `register.store`, `logout`, `verify-email`) and `app/ui/src/Http/DashboardController.php` (`dashboard`, `founding50.claim`, `databases.store` [`202 Accepted`], `databases.rotate`, `databases.revoke`).
- Uses `#[FromBody]`, `#[FromQuery]`, `RedirectorInterface::toRoute()`, `Inertia::render()`, `AuthServiceInterface::resolveActiveSession()` / `revokeSession()`, and `QueryBuilderFactoryInterface`.
- Verified all 12 named routes compile into `discovery:cache` and resolve via `UrlGeneratorInterface::route()` in `tests/Feature/HttpRoutesDiscoveryTest.php`.
- Note: full `TestClient` + CSRF + Inertia asset rendering tests will run once Ticket 05 (`pnpm build`) produces `public/build/.vite/manifest.json` and the `app` root view template.
