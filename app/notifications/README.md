# app/notifications

Minimized, secret-free operational alerting module for `utomo.app`.

- Ships `EmailAlertChannel` (`marko/mail-smtp` → Mailpit local / Brevo prod) behind `AlertChannelInterface`.
- Optional future channels (e.g. Telegram) can implement `AlertChannelInterface` without changing callers.
- Rejects forbidden secret/SQL/password/token keys via allowlist before delivery.
- Alert delivery/ACK state (`sent` | `failed` | `acknowledged`) is strictly separate from incident containment.
