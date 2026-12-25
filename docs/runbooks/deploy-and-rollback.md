# Deploy & Rollback Runbook (`utomo.app` Control Plane)

Target topology (`ADR 0010`): `1×` Oracle Cloud Always Free `VM.Standard.A1.Flex` (`2 OCPU / 12 GB RAM`) running `caddy`, `app` (RoadRunner, `LOG_HANDLERS=stream`), `control_plane_pg`, and `redis`.

## Prerequisites
- `/opt/utomo.app/.env.production` created via `scripts/setup-prod.sh` (`chmod 600`).
- Cloudflare DNS `A` record for `APP_DOMAIN` points to the Oracle public IP.
- GitHub repository `production` environment secrets configured: `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_SSH_KEY`.

## Standard Deploy (via GitHub Actions or Manual SSH)
1. Ensure CI passes on `main` (Pest + `composer audit --locked` + `pnpm build`).
2. Trigger the `CI / CD` workflow manually (`workflow_dispatch`) to run the `deploy` job.
3. The deploy job records `.last_deployed_sha`, builds the `app` image, runs `marko db:migrate` **once** (never concurrently per container startup — `ADR 0011`), rebuilds `discovery:cache`, and restarts `app` + `caddy`.
4. Verify:
   ```bash
   curl -fsS "https://${APP_DOMAIN}/healthz"
   docker compose --env-file .env.production -f docker-compose.prod.yml ps
   ```

## Rollback Procedure
1. If a deploy fails healthcheck or introduces a regression:
   ```bash
   cd /opt/utomo.app
   git checkout --detach "$(cat .last_deployed_sha)"
   docker compose --env-file .env.production -f docker-compose.prod.yml build app
   docker compose --env-file .env.production -f docker-compose.prod.yml run --rm --no-deps app ./vendor/bin/marko discovery:cache
   docker compose --env-file .env.production -f docker-compose.prod.yml up -d --wait app caddy
   ```
2. If a database migration must be reverted, run `./vendor/bin/marko db:rollback` **only** after verifying no production rows depend on the new schema.
3. If isolation or headroom is uncertain during rollback, immediately set `CAPACITY_ADMISSION_PAUSED=true` in `.env.production` and restart `app` (`DL-912`).
