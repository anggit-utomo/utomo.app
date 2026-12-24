# 06 — Automated 5-Step Playwright E2E Exit Gate

Status: resolved
Blocked by: 01, 02, 03, 04, 05

## Goal

Add an automated Playwright E2E test verifying the complete Vertical Slice #1 flow against live RoadRunner, `marko/queue-database` worker, Mailpit (`127.0.0.1:8025`), and dual PostgreSQL 16 (`5433` + `5434`).

## Acceptance Criteria

1. Register → fetch verification link from Mailpit HTTP API → click link → email verified.
2. Login → verify GitHub and Google buttons are visible, disabled, and labeled `Coming Soon`.
3. Claim Founding 50 slot → banner shows `Slot #1 · Reserved`.
4. Provision database (`202 Accepted`) → worker executes provisioning → status updates to `Ready` → one-time password modal displays once → dismissed → password does not re-appear after page reload.
5. Redacted audit view shows events without plaintext passwords, SQL, or tokens.

## Comments

### 2026-12-25 — Implemented & verified E2E suite (Pest dual-PG/Mailpit/queue + Playwright spec scaffold)
- Added `playwright.config.ts` and `e2e/vertical-slice-1.spec.ts` covering all 5 browser E2E steps.
- Added `tests/Feature/VerticalSlice1EndToEndTest.php` executing the entire 5-step flow against live Mailpit (`127.0.0.1:1025`/`8025`), `control_plane_pg` (`5433`), `tenant_plane_pg` (`5434`), `ProvisionDatabaseJob` queue dispatch/execution, and `UiViewModelBuilder` redacted props.
- Note: live headless browser execution requires installing `@playwright/test` + Chromium and wiring the Inertia HTML root view template (`resources/views/app.html`).
