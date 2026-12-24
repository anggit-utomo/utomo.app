# 01 — Verify Local Docker Services & RoadRunner Runtime

Status: ready-for-agent
Blocked by: none

## Goal

Start and verify the local Docker Compose services (`control_plane_pg`, `tenant_plane_pg` with `log_connections=on` / `log_statement=none`, `mailpit`, `rustfs`) and confirm `marko/roadrunner` boots cleanly without writing worker output to `stdout`.

## Acceptance Criteria

- `docker compose up -d` brings all four services healthy/running.
- `tenant_plane_pg` has `log_connections=on`, `log_disconnections=on`, `log_statement=none`.
- Mailpit UI responds at `http://localhost:8025` and RustFS API responds at `http://localhost:9000`.
- `php vendor/bin/marko discovery:cache` exits `0`.
