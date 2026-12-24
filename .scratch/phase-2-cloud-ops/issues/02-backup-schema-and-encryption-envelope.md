# 02 — `app/backup` Schema & AES-256-GCM Encryption Envelope

Status: resolved
Blocked by: none

## Goal

Add `config/backup.php` (`BACKUP_ENCRYPTION_KEY`, `BACKUP_KEY_VERSION`), `backup_artifacts` migration + entity, and an AES-256-GCM encryption envelope service (separate key custody from `ENCRYPTION_KEY`, SHA-256 ciphertext checksum, manifest metadata without secrets).

## Acceptance Criteria

- Fails loudly with a domain `MarkoException` if `BACKUP_ENCRYPTION_KEY` is missing or wrong length.
- Round-trips encrypt → decrypt cleanly with authenticated tag (tampered ciphertext fails decryption).
- Stores `key_version`, `ciphertext_sha256`, and `byte_size` in `backup_artifacts` — never stores plaintext keys or dump contents in DB.

## Comments

### 2026-12-25 — Implemented & verified (`app/backup` schema + AES-256-GCM envelope)
- Added `config/backup.php` (`BACKUP_KEY_VERSION`, `BACKUP_ENCRYPTION_KEY`, `BACKUP_S3_PREFIX`).
- Added migration `database/migrations/20261225010600_create_backup_artifacts.php` (with composite FK to `database_resources (tenant_id, id, generation)`) and entity `BackupArtifact`.
- Added `BackupStatus` enum, `BackupException`, `BackupEnvelopeInterface`, and `AesGcmBackupEnvelope` (strict 32-byte key validation, 12-byte IV, 16-byte GCM tag, AAD binding, SHA-256 checksum check).
- Verified in `app/backup/tests/Unit/AesGcmBackupEnvelopeTest.php`.
