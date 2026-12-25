# Real Evidence Gate Runbook (`RG-01..14`, Pre-Founding 20 Wave 1)

Complete and record **real production evidence** for every gate below **before** switching `CAPACITY_ADMISSION_PAUSED=false` to admit Wave 1 of **Founding 20** (`ADR 0010`).

## Automated Pre-Checks (Run on CI & Before Launch)
- [ ] `composer audit --locked` passes with zero unmitigated advisories.
- [ ] Full Pest feature suite passes (`ContainerBindingsTest`, `RedisCacheTest`, `CsrfAndSecurityHeadersTest`, `MultiMemberTenancyTest`, `OidcAuthTest`, `CapacityAdmissionGateTest`, `RateLimitingRedisTest`, `BillingFounding50Test`, `DatabaseLifecycleTest`, `IsolationStressAndNegativeTest`).
- [ ] `pnpm build` succeeds cleanly.
- [ ] Historical docs archive integrity: `shasum -a 256 -c ../docs/SHA256SUMS` exits `0`.

## Live Control-Plane & Data-Plane Verification
1. **Health & Security Headers:**
   - `curl -sI "https://${APP_DOMAIN}/healthz"` returns HTTP `200` with `Strict-Transport-Security`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, and `Content-Security-Policy` (without `unsafe-eval`).
2. **CSRF Protection:**
   - `POST /databases` without `X-CSRF-Token` returns HTTP `419`.
3. **Redis Rate Limiting:**
   - Exceeding `POST /register` threshold (5/60s) returns HTTP `429` with `Retry-After`.
4. **Brevo SMTP Delivery:**
   - Register a smoke principal and verify the email verification link arrives via Brevo SMTP and verifies cleanly.
5. **RoadRunner Stdout Invariant:**
   - Inspect container logs confirming zero non-RPC PHP diagnostics on `stdout` (`LOG_HANDLERS=stream`).
6. **External `Activation` Proof:**
   - Provision a smoke database, confirm internal probes and Studio-only activity do **not** trigger `Activation`, then connect with an external `psql` client and confirm `activated_at` is recorded.
7. **Revocation Drill:**
   - Keep an active external `psql` session open, call credential revoke / database suspend, confirm the session is terminated immediately and `0` sessions survive (`pg_stat_activity`).
8. **Admission Pause Gate (`DL-912`):**
   - Confirm `CAPACITY_ADMISSION_PAUSED=true` rejects `POST /databases` cleanly with HTTP `503` even for a Founding 20 slot holder.
9. **Alternating-Tenant Isolation Stress Check (`I02`):**
   - Confirm `IsolationStressAndNegativeTest` passes across 24 alternating calls on real PostgreSQL 16 with zero leaked state (`current_user`, `search_path`, temp tables, `statement_timeout`).
10. **Backup / Restore Drill Dependency:**
   - *Note:* Live `pg_dump` / `pg_restore` CLI runner & Cloudflare R2 isolated restore drill are deferred to **Phase 6** (`.scratch/phase-6-horizontal-scaling-and-deferred-ops/spec.md`). Complete that drill before relaxing recovery expectations beyond manual `pg_dump` backups.

## Sign-Off
Only flip `CAPACITY_ADMISSION_PAUSED=false` once checks 1–8 pass and are recorded with timestamps (never include raw passwords, tokens, or SQL payloads in evidence notes).
