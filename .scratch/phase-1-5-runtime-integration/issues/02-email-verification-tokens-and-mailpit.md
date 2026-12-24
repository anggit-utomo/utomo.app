# 02 — Email Verification Tokens & Mailpit SMTP Delivery

Status: ready-for-agent
Blocked by: none

## Goal

Add `email_verification_tokens` table (storing SHA-256 token digests only, single-use `used_at`, `expires_at`), entity `EmailVerificationToken`, and `marko/mail-smtp` email sender wired to local Mailpit (`127.0.0.1:1025`).

## Acceptance Criteria

- Registering sends a verification email to Mailpit containing a single-use verification link.
- Database stores only the SHA-256 digest of the token (zero plaintext token).
- Clicking the link marks `used_at` and `principals.email_verified_at`; reusing or using an expired token fails cleanly with a domain `MarkoException`.
- Users can log in while unverified (`Unverified` banner shown), while Founding 50 claim stays blocked until verified.
