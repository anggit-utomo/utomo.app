# 04 — Interactive Production Provisioning Wizard

**Labels:** `ready-for-agent`  
**Depends on:** `02`

## Goal
Provide an interactive bash wizard (`scripts/setup-prod.sh`) guiding the owner through server bootstrap, Cloudflare DNS checks, Caddy domain config, and `.env.production` generation using the owner's existing credentials.

## Acceptance Criteria
- Prompts securely (`read -rs`) for Brevo SMTP, Cloudflare R2, `ENCRYPTION_KEY`, `URL_SIGNING_KEY`, `BACKUP_ENCRYPTION_KEY`, and PG passwords — never echoes or commits secrets.
- Writes `.env.production` with `chmod 600` and validates required keys.
- Verifies DNS resolution and container healthchecks.
