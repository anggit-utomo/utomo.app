# Phase 2 — Cloud Lifecycle, Encrypted Backup/Restore & Alerting

## Status

Ready for implementation (all frontier decisions locked via `/grill-with-docs`).

## Locked Decisions

- **Module boundaries (Q1 = Yes):** Three granular Marko modules under `utomo.app/app/` (`extra.marko.module: true`, Query Builder first, `module.php` DI contracts):
  - `app/lifecycle/` — desired vs. effective state, pause/suspend/resume/delete, generation integrity, and verified physical reclamation.
  - `app/backup/` — encrypted logical backups (`pg_dump -Fc`), manifest & SHA-256 checksum, retention, and isolated restore verification.
  - `app/notifications/` — minimized, secret-free operational alerts with strict separation between delivery/ACK and incident containment.
- **Encryption key custody (Q2 = A):** Separate `BACKUP_ENCRYPTION_KEY` (`config/backup.php`) + `key_version` in manifest metadata (AES-256-GCM via `marko/encryption-openssl`; key never stored in DB or object storage).
- **Backup format & destination (Q3 = A):** Encrypted `pg_dump -Fc` uploaded via `BackupDestinationInterface` → `S3BackupDestination` (`marko/filesystem-s3`: RustFS locally `127.0.0.1:9002`, Cloudflare R2 in production). **Post-beta enhancement only:** optional customer-connected **Google Drive** destination can plug into `BackupDestinationInterface` later (out of scope for public beta).
- **Restore isolation (Q4 = A):** Restores **always** target a brand-new isolated database/generation and verify integrity; never overwrite an active tenant database in-place.
- **Alert channel (Q5 = A):** Email-only via `AlertChannelInterface` → `EmailAlertChannel` (`marko/mail-smtp`: Mailpit locally / Brevo prod); Telegram deferred as future driver.
- **Delete & reclamation (Q6 = A):** Durable `Operation Intent` → terminate active sessions → verify `0` surviving sessions → `DROP DATABASE` & `DROP ROLE` → verify absence in `pg_database`/`pg_roles` → mark `status = 'deleted'` + record `reclamation_verified` evidence (no reuse of stale `db_name`/`role_name`/generation).
