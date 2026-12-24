# app/backup

Encrypted logical backup (`pg_dump -Fc` + AES-256-GCM envelope) and isolated restore verification module for `utomo.app`.

- Separate `BACKUP_ENCRYPTION_KEY` custody (`key_version` stored in manifest/DB; key never persisted in DB or object storage).
- Pluggable `BackupDestinationInterface` (`S3BackupDestination` for RustFS locally / Cloudflare R2 in production; optional post-beta customer Google Drive destination can plug in later).
- Restores always target a brand-new isolated database and never overwrite active tenant databases in-place.
