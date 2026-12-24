# 02 — `app/backup` Schema & AES-256-GCM Encryption Envelope

Status: ready-for-agent
Blocked by: none

## Goal

Add `config/backup.php` (`BACKUP_ENCRYPTION_KEY`, `BACKUP_KEY_VERSION`), `backup_artifacts` migration + entity, and an AES-256-GCM encryption envelope service (separate key custody from `ENCRYPTION_KEY`, SHA-256 ciphertext checksum, manifest metadata without secrets).

## Acceptance Criteria

- Fails loudly with a domain `MarkoException` if `BACKUP_ENCRYPTION_KEY` is missing or wrong length.
- Round-trips encrypt → decrypt cleanly with authenticated tag (tampered ciphertext fails decryption).
- Stores `key_version`, `ciphertext_sha256`, and `byte_size` in `backup_artifacts` — never stores plaintext keys or dump contents in DB.
