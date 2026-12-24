# 04 — HTTP Routes & `marko/inertia-vue` Controllers

Status: ready-for-agent
Blocked by: 02, 03

## Goal

Wire named routes, `#[Middleware]`, CSRF protection, and Inertia controllers across `app/identity`, `app/billing`, `app/provisioning`, and `app/ui` using Marko routing conventions (`#[FromBody]`, `#[FromQuery]`, `UrlGeneratorInterface::route()`, `RedirectorInterface::toRoute()`).

## Acceptance Criteria

- Auth routes: `GET /login`, `POST /login`, `GET /register`, `POST /register`, `POST /logout`, `GET /verify-email`.
- Dashboard & actions: `GET /`, `POST /founding50/claim`, `POST /databases` (`202 Accepted`), `POST /databases/{id}/rotate`, `POST /databases/{id}/revoke`.
- Session revocation takes effect immediately on the next request.
- All controllers tested with `TestClient` and CSRF enabled (not disabled).
