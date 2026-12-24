# 01 — RoadRunner Binary & HTTP Boot Smoke Test

Status: resolved
Blocked by: none

## Goal

Install the local RoadRunner (`rr`) binary (gitignored), confirm `.rr.yaml` worker protocol hygiene (`STDOUT_BYTES=0`, `stderr` logging only), and verify a live `/healthz` HTTP response.

## Acceptance Criteria

- `rr` binary installed locally and excluded from git via `.gitignore`.
- `GET /healthz` served through RoadRunner returns `200 OK` without leaking worker output to `stdout`.
- No secrets or `.env` committed.

## Comments

### 2026-12-25 — Installed & smoke-tested (`rr v3.5.1` on `darwin-arm64`)
- Installed `spiral/roadrunner-cli` (`^3.1`) as a dev dependency and downloaded RoadRunner `v3.5.1` (`./vendor/bin/rr get-binary`).
- Added `/rr` and `/.phpunit.cache/` to `.gitignore`.
- Added `app/ui/src/Http/HealthController.php` (`#[Get('/healthz', name: 'healthz')]`) returning `{"status":"ok"}`.
- Verified live `./rr serve -c .rr.yaml` + `GET http://127.0.0.1:8000/healthz` → **`200 OK`**, `{"status":"ok"}`, `15ms`, clean `stderr` JSON logs, zero worker stdout leakage.
