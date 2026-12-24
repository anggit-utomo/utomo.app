# Phase 1.5 — Vertical Slice #1 Runtime Integration

## Status

Ready for implementation (all frontier decisions locked via `/grill-with-docs`).

## Locked Decisions

- **Runtime order (Q1):** Complete full end-to-end runtime integration for Vertical Slice #1 before starting Phase 2 (`app/lifecycle`, `app/backup`, `app/notifications`).
- **HTTP Server (Q2 = A):** Install RoadRunner (`rr`) binary locally (gitignored) for production parity (`stderr` logging, persistent worker isolation, `STDOUT_BYTES=0`).
- **Email verification UX (Q3 = A):** Users may sign in and view the dashboard in `Unverified` state, but Founding 50 claim remains blocked until the Mailpit SMTP verification link is clicked.
- **Email verification tokens (Q6 = A):** New `email_verification_tokens` table storing SHA-256 token digests (never plaintext), `expires_at`, and `used_at` (single-use).
- **Frontend toolchain (Q4 = A):** `pnpm` at `utomo.app/` root with Vite + Vue 3 + Tailwind CSS 4 + `shadcn-vue` adapted to Vega Design System (`app/ui/resources/`).
- **Exit gate (Q5 = Yes):** Automated 5-step Playwright E2E flow against live RoadRunner, queue worker, Mailpit (`127.0.0.1:8025`), and dual PostgreSQL 16 (`5433` + `5434`).

## End-to-End Flow

1. Register → fetch verification email via Mailpit API → click link → principal email verified.
2. Login (verify GitHub & Google buttons are visible, disabled, and labeled `Coming Soon`).
3. Claim Founding 50 slot (banner shows `Slot #1 · Reserved`, `benefit_started_at = NULL`).
4. Provision database (`202 Accepted` → `marko/queue-database` worker executes `PA-D02-02` → status becomes `Ready` → one-time password modal displays once → dismissed → never re-displayed on reload).
5. Inspect redacted audit view (no plaintext passwords, SQL, or tokens).
