# 06 — Automated 5-Step Playwright E2E Exit Gate

Status: ready-for-agent
Blocked by: 01, 02, 03, 04, 05

## Goal

Add an automated Playwright E2E test verifying the complete Vertical Slice #1 flow against live RoadRunner, `marko/queue-database` worker, Mailpit (`127.0.0.1:8025`), and dual PostgreSQL 16 (`5433` + `5434`).

## Acceptance Criteria

1. Register → fetch verification link from Mailpit HTTP API → click link → email verified.
2. Login → verify GitHub and Google buttons are visible, disabled, and labeled `Coming Soon`.
3. Claim Founding 50 slot → banner shows `Slot #1 · Reserved`.
4. Provision database (`202 Accepted`) → worker executes provisioning → status updates to `Ready` → one-time password modal displays once → dismissed → password does not re-appear after page reload.
5. Redacted audit view shows events without plaintext passwords, SQL, or tokens.
