# 03 — `BackupDestinationInterface`, S3/RustFS Upload & Isolated Restore Verification

Status: resolved
Blocked by: 02

## Goal

Implement `BackupDestinationInterface` and `S3BackupDestination` (`marko/filesystem-s3` targeting local RustFS `127.0.0.1:9002` / prod Cloudflare R2), logical backup pipeline (`pg_dump -Fc` → encrypt → upload + manifest), and **isolated restore verification** into a brand-new database without overwriting active tenant DBs.

## Acceptance Criteria

- Uploads encrypted artifact + JSON manifest to S3/RustFS and verifies `ciphertext_sha256` on download.
- Isolated restore creates a fresh temporary/new database, restores the decrypted dump, verifies readability, and never touches any existing tenant database.
- `BackupDestinationInterface` keeps destination pluggable so optional post-beta **Google Drive** support requires only a new driver (out of scope for beta).

## Comments

### 2026-12-25 — Implemented & verified (`BackupDestinationInterface` + `S3BackupDestination` + `BackupCoordinator`)
- Added `BackupDestinationInterface` (pluggable for future post-beta customer Google Drive destination), `S3BackupDestination` (using Marko `FilesystemInterface` + `JsonEncoder::encode()`), `BackupCoordinatorInterface`, `BackupCoordinator`, and `app/backup/module.php` bindings.
- `verifyIsolatedRestore()` enforces tenant ownership, verifies `ciphertext_sha256` + AES-256-GCM tag + AAD, always passes a brand-new `utomo_restore_*` isolated DB name, updates `status = 'restored_verified'` + `restored_verified_at`, and records redacted audit events.
- Verified in `tests/Feature/BackupAndIsolatedRestoreTest.php`.
