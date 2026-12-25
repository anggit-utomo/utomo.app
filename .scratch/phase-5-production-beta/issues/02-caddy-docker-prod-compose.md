# 02 — Production Compose & Caddy Reverse Proxy

**Labels:** `ready-for-agent`  
**Depends on:** None

## Goal
Add production deployment manifests (`docker-compose.prod.yml` and `Caddyfile`) for the Oracle `2 OCPU / 12 GB RAM` control plane and Cloudflare-managed domain.

## Acceptance Criteria
- `Caddyfile` terminates HTTPS (Let's Encrypt) and proxies traffic cleanly to RoadRunner (`127.0.0.1:8080`).
- `docker-compose.prod.yml` runs `app` (RoadRunner with `LOG_HANDLERS=stream`), `control_plane_pg`, `redis`, and `caddy` with healthchecks and `restart: unless-stopped`.
- No secrets committed; all env vars sourced from `.env.production`.
- RoadRunner stdout invariant preserved (`STDOUT_BYTES=0`).
