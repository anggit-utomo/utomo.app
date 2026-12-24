# Use Email+Password (`session-database`) First, With OIDC Buttons Marked Coming Soon

Authentication in v1 uses email + password (Argon2id), email verification via `marko/mail-smtp` (Mailpit locally, Brevo in production), and database-backed sessions (`marko/session-database`). **GitHub** and **Google** login buttons are rendered as disabled with a **`Coming Soon`** label, while the identity schema leaves room for OIDC linking later.

## Consequences

- Session revocation takes effect immediately across all persistent RoadRunner workers because sessions are checked server-side in `control_plane_pg`.
- Unified `Tenant` (`personal` | `organization`) auto-provisions one personal `Tenant` + default `Project` on signup; removing the last owner is forbidden.
