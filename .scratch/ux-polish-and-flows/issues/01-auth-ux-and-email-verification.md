# 01: Auth UX & Email Verification flow

**What to build:** Developers signing in, registering, or clicking an email verification link get a complete, recoverable flow with clear cross-links between Sign In and Register, inline validation errors that preserve non-secret inputs, rate-limit and session-expiry alerts, loading states on submit, and a dedicated Email Verification page with resend support instead of raw JSON errors.

**Blocked by:** None (can start immediately)

**Status:** ready-for-agent

- [ ] Sign In links to Register, and Register links back to Sign In.
- [ ] Invalid login credentials re-render Sign In with HTTP `422`, preserve the entered email, and display a generic message (`Invalid email or password.`).
- [ ] Duplicate email, invalid email, or weak password on Register re-render with HTTP `422`, preserve non-secret fields, and display field-level errors.
- [ ] Rate-limited (`429`) and session/CSRF-expired (`419`) responses render clear inline alerts rather than raw error payloads.
- [ ] Submit buttons disable and show a spinner with ellipsis label (`Signing in…`, `Creating account…`) while submitting.
- [ ] Opening the email verification link renders a dedicated Inertia page for both verified success (with CTA to Dashboard) and invalid/expired link (with a resend verification action).
- [ ] Resending verification email is rate-limited and gives clear success or error feedback.
