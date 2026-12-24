# 04 — `app/notifications` Module (`AlertChannelInterface` + Mailpit Email Driver)

Status: ready-for-agent
Blocked by: none

## Goal

Scaffold `app/notifications` (`App\Notifications\`) with `AlertChannelInterface`, `EmailAlertChannel` (`marko/mail-smtp` → Mailpit local / Brevo prod), secret-free minimized alert payload enforcement, and strict separation between delivery/ACK and incident containment.

## Acceptance Criteria

- Rejects forbidden secret/SQL/password/token keys in alert payloads via allowlist.
- Delivers alert emails cleanly to Mailpit (`127.0.0.1:1025`).
- Records delivery status (`sent` / `failed` / `acknowledged`) strictly separate from resource containment state.
