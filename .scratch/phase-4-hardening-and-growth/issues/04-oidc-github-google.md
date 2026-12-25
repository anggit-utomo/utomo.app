# 04 — OIDC GitHub & Google Providers with Safe Account Linking (`F02`)

**Labels:** `ready-for-agent`  
**Depends on:** `02`

## Goal
Implement contract-first OIDC sign-in replacing disabled `Coming Soon` buttons when env credentials are present.

## Scope
- `OidcProviderInterface` + `GitHubOidcProvider` & `GoogleOidcProvider` (env-gated via `GITHUB_CLIENT_ID`/`SECRET`, `GOOGLE_CLIENT_ID`/`SECRET`).
- Session-bound `state` and `nonce` verification against CSRF/replay.
- Dual-verified safe account linking: auto-link only when existing `Principal.email_verified_at !== null` AND provider returns `email_verified === true`.
- `Redacted Audit Event` for link/login outcomes (never store provider access/refresh tokens in audit logs).

## Acceptance Criteria
- Invalid/missing `state` or `nonce` fails loudly.
- Unverified email on either side refuses auto-link.
- Unconfigured provider fails closed cleanly without breaking local password auth.
