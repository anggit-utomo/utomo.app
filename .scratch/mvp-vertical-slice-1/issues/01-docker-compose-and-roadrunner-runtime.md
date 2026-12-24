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

## Answer

Verified on 2026-12-24:
- Host port `9000` was already bound by local `php-fpm`, so RustFS API host port was mapped to `127.0.0.1:9002:9000` in `docker-compose.yml` and updated in `.env.example` / `.env` (`S3_ENDPOINT=http://127.0.0.1:9002`).
- All four containers are **Healthy**: `utomo_control_plane_pg` (`5433`), `utomo_tenant_plane_pg` (`5434`), `utomo_mailpit` (`1025`/`8025`), `utomo_rustfs` (`9002`/`9001`).
- `utomo_tenant_plane_pg`: `log_connections=on`, `log_disconnections=on`, `log_statement=none`, `log_destination=stderr`.
- `utomo_control_plane_pg`: connected cleanly (`utomo_control|utomo_control_admin`).
- `MAILPIT_HTTP=200` (`http://127.0.0.1:8025/`) and `RUSTFS_API_HEALTH=200` (`http://127.0.0.1:9002/health`).
- `php -l vendor/marko/roadrunner/worker.php`: no syntax errors.
- `php vendor/bin/marko discovery:cache`: exited `0` (`46 modules`, `39 commands`, `4 entities`, `3 global middleware`).
