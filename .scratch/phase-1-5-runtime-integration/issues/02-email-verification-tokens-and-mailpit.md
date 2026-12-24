# 02 — Email Verification Tokens & Mailpit SMTP Delivery

Status: resolved
Blocked by: none

## Goal

Add `email_verification_tokens` table (storing SHA-256 token digests only, single-use `used_at`, `expires_at`), entity `EmailVerificationToken`, and `marko/mail-smtp` email sender wired to local Mailpit (`127.0.0.1:1025`).

## Acceptance Criteria

- Registering sends a verification email to Mailpit containing a single-use verification link.
- Database stores only the SHA-256 digest of the token (zero plaintext token).
- Clicking the link marks `used_at` and `principals.email_verified_at`; reusing or using an expired token fails cleanly with a domain `MarkoException`.
- Users can log in while unverified (`Unverified` banner shown), while Founding 50 claim stays blocked until verified.

## Comments

### 2026-12-25 — Implemented & verified (real Mailpit SMTP + SHA-256 single-use tokens)
- Added `config/mail.php` reading `MAIL_*` via `Marko\Config\Env` (`mail.smtp` matching `MailConfig::driverConfig('smtp')`).
- Added migration `database/migrations/20261225003300_create_email_verification_tokens.php` and entity `app/identity/src/Entity/EmailVerificationToken.php`.
- Added `EmailVerificationServiceInterface`, `EmailVerificationService` (Marko `QueryBuilderFactoryInterface`, `Sql::expr()`, `TransactionInterface`, `lockForUpdate()`, `MailerInterface`), `module.php` binding, and `AuthenticationException::invalidVerificationToken()` / `expiredVerificationToken()`.
- Verified in `tests/Feature/EmailVerificationMailpitTest.php` against live Mailpit (`127.0.0.1:1025` SMTP + `127.0.0.1:8025` HTTP API) — **1 passed (13 assertions)**; `discovery:cache` shows **`52 modules`, `17 entities`, `1 route`**.
