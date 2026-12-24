# 01 — Verify Local Docker Services & RoadRunner Runtime

Status: resolved
Blocked by: none

## Goal

Start and verify the local Docker Compose services (`control_plane_pg`, `tenant_plane_pg` with `log_connections=on` / `log_statement=none`, `mailpit`, `rustfs`) and confirm `marko/roadrunner` boots cleanly without writing worker output to `stdout`.

## Acceptance Criteria

- `docker compose up -d` brings all four services healthy/running.
- `tenant_plane_pg` has `log_connections=on`, `log_disconnections=on`, `log_statement=none`.
- Mailpit UI responds at `http://localhost:8025` and RustFS API responds at `http://localhost:9002`.
- `php vendor/bin/marko discovery:cache` exits `0`.

## Comments

### 2026-12-24 — Initial verification
- Host port `9000` was already bound by local `php-fpm`, so RustFS API host port was mapped to `127.0.0.1:9002:9000` in `docker-compose.yml` and updated in `.env.example` / `.env` (`S3_ENDPOINT=http://127.0.0.1:9002`). This intentionally updates the original AC port from `9000` to `9002`.
- `utomo_tenant_plane_pg`: `log_connections=on`, `log_disconnections=on`, `log_statement=none`, `log_destination=stderr`.
- `utomo_control_plane_pg`: connected cleanly (`utomo_control|utomo_control_admin`).
- `php -l vendor/marko/roadrunner/worker.php`: no syntax errors.
- `php vendor/bin/marko discovery:cache`: exited `0` (`46 modules`, `39 commands`, `4 entities`, `3 global middleware`).

### 2026-12-24 — Code-review fixes
- Verified AC URLs with `localhost`: `MAILPIT_LOCALHOST=200` (`http://localhost:8025/`) and `RUSTFS_LOCALHOST=200` (`http://localhost:9002/health`).
- Exact Docker container states via `docker inspect`:
  - `utomo_control_plane_pg`: `running` / `health=healthy`
  - `utomo_tenant_plane_pg`: `running` / `health=healthy`
  - `utomo_mailpit`: `running` / `health=healthy` (image built-in healthcheck)
  - `utomo_rustfs`: `running` / `health=none` (no healthcheck defined in image or compose)
- Verified application boot emits zero bytes to `stdout`: `Marko\Core\Application::boot(__DIR__)` inside `ob_start()` returned `STDOUT_BYTES=0`, `BOOT_OK=1`.
- Limitation noted: the `rr` binary (`spiral/roadrunner-cli` + `./vendor/bin/rr get-binary`) is not installed yet in `vendor/bin/` or `PATH`, so full RoadRunner HTTP server startup has not been executed yet.
