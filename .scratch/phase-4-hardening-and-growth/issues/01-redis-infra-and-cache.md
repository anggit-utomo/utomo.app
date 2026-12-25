# 01 — Add Redis (`utomo_redis`) to Local Infra & Wire `marko/cache-redis`

**Labels:** `ready-for-agent`  
**Depends on:** None

## Goal
Add Redis to `docker-compose.yml` and `.env.example`, and configure `marko/cache-redis` for cache & rate limiter backing (`ADR 0009`).

## Acceptance Criteria
- `utomo_redis` starts cleanly on `127.0.0.1:6379` with healthcheck.
- `REDIS_HOST` / `REDIS_PORT` documented in `.env.example` and `config/cache.php`.
- Redis connectivity verified in a Pest feature test.
