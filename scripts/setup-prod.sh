#!/usr/bin/env bash
set -euo pipefail

# Interactive production environment setup wizard for utomo.app (ADR 0010).
# Prompts securely for credentials without echoing or committing secrets.

ENV_FILE="${1:-.env.production}"

if [[ -f "$ENV_FILE" ]]; then
  read -r -p "$ENV_FILE already exists. Overwrite? [y/N] " CONFIRM
  if [[ ! "$CONFIRM" =~ ^[Yy]$ ]]; then
    echo "Aborted without modifying $ENV_FILE."
    exit 0
  fi
fi

prompt_value() {
  local label="$1"
  local default="${2:-}"
  local val=""
  if [[ -n "$default" ]]; then
    read -r -p "$label [$default]: " val
    echo "${val:-$default}"
  else
    while [[ -z "$val" ]]; do
      read -r -p "$label: " val
    done
    echo "$val"
  fi
}

prompt_secret() {
  local label="$1"
  local val=""
  while [[ -z "$val" ]]; do
    read -r -s -p "$label (hidden): " val
    echo "" >&2
  done
  echo "$val"
}

echo "=== utomo.app Production Setup Wizard (ADR 0010) ==="

APP_DOMAIN="$(prompt_value 'Public domain (managed in Cloudflare DNS)' 'app.utomo.app')"
APP_URL="https://${APP_DOMAIN}"

echo "--- Control Plane PostgreSQL ---"
CONTROL_DB_DATABASE="$(prompt_value 'CONTROL_DB_DATABASE' 'utomo_control')"
CONTROL_DB_USER="$(prompt_value 'CONTROL_DB_USER' 'utomo_control_admin')"
CONTROL_DB_PASSWORD="$(prompt_secret 'CONTROL_DB_PASSWORD')"

echo "--- Data Plane PostgreSQL 16 (single VPS, PA-D02-02) ---"
TENANT_ADMIN_DB_HOST="$(prompt_value 'TENANT_ADMIN_DB_HOST')"
TENANT_ADMIN_DB_PORT="$(prompt_value 'TENANT_ADMIN_DB_PORT' '5432')"
TENANT_ADMIN_DB_USER="$(prompt_value 'TENANT_ADMIN_DB_USER' 'utomo_tenant_admin')"
TENANT_ADMIN_DB_PASSWORD="$(prompt_secret 'TENANT_ADMIN_DB_PASSWORD')"

STUDIO_AGENT_DB_USER="$(prompt_value 'STUDIO_AGENT_DB_USER' 'utomo_studio_agent')"
STUDIO_AGENT_DB_PASSWORD="$(prompt_secret 'STUDIO_AGENT_DB_PASSWORD')"

echo "--- Redis ---"
REDIS_PASSWORD="$(prompt_secret 'REDIS_PASSWORD')"

echo "--- Application & Backup Keys ---"
ENCRYPTION_KEY="$(prompt_secret 'ENCRYPTION_KEY')"
URL_SIGNING_KEY="$(prompt_secret 'URL_SIGNING_KEY')"
BACKUP_ENCRYPTION_KEY="$(prompt_secret 'BACKUP_ENCRYPTION_KEY')"

echo "--- Brevo SMTP ---"
MAIL_HOST="$(prompt_value 'MAIL_HOST' 'smtp-relay.brevo.com')"
MAIL_PORT="$(prompt_value 'MAIL_PORT' '587')"
MAIL_USERNAME="$(prompt_value 'MAIL_USERNAME')"
MAIL_PASSWORD="$(prompt_secret 'MAIL_PASSWORD')"
MAIL_FROM_ADDRESS="$(prompt_value 'MAIL_FROM_ADDRESS' 'no-reply@utomo.app')"

echo "--- Cloudflare R2 Object Storage ---"
S3_ENDPOINT="$(prompt_value 'S3_ENDPOINT (e.g. https://<account>.r2.cloudflarestorage.com)')"
S3_BUCKET="$(prompt_value 'S3_BUCKET')"
S3_ACCESS_KEY="$(prompt_secret 'S3_ACCESS_KEY')"
S3_SECRET_KEY="$(prompt_secret 'S3_SECRET_KEY')"

echo "--- Admission Gate (DL-912) ---"
CAPACITY_ADMISSION_PAUSED="$(prompt_value 'Start with CAPACITY_ADMISSION_PAUSED' 'true')"

umask 077
cat > "$ENV_FILE" <<EOF
APP_ENV=production
APP_DEBUG=false
APP_DOMAIN=${APP_DOMAIN}
APP_URL=${APP_URL}
LOG_HANDLERS=stream

ENCRYPTION_KEY=${ENCRYPTION_KEY}
URL_SIGNING_KEY=${URL_SIGNING_KEY}
BACKUP_ENCRYPTION_KEY=${BACKUP_ENCRYPTION_KEY}

CONTROL_DB_HOST=control_plane_pg
CONTROL_DB_PORT=5432
CONTROL_DB_DATABASE=${CONTROL_DB_DATABASE}
CONTROL_DB_USER=${CONTROL_DB_USER}
CONTROL_DB_PASSWORD=${CONTROL_DB_PASSWORD}

TENANT_ADMIN_DB_HOST=${TENANT_ADMIN_DB_HOST}
TENANT_ADMIN_DB_PORT=${TENANT_ADMIN_DB_PORT}
TENANT_ADMIN_DB_DATABASE=postgres
TENANT_ADMIN_DB_USER=${TENANT_ADMIN_DB_USER}
TENANT_ADMIN_DB_PASSWORD=${TENANT_ADMIN_DB_PASSWORD}

STUDIO_AGENT_DB_HOST=${TENANT_ADMIN_DB_HOST}
STUDIO_AGENT_DB_PORT=${TENANT_ADMIN_DB_PORT}
STUDIO_AGENT_DB_USER=${STUDIO_AGENT_DB_USER}
STUDIO_AGENT_DB_PASSWORD=${STUDIO_AGENT_DB_PASSWORD}
STUDIO_APPLICATION_NAME=utomo-studio

ACTIVATION_EXCLUDED_ROLES=utomo_tenant_admin,utomo_control_probe,utomo_studio_agent
ACTIVATION_EXCLUDED_APPS=utomo-control-plane,utomo-health-probe,utomo-studio

REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=${REDIS_PASSWORD}
REDIS_DATABASE=0

MAIL_HOST=${MAIL_HOST}
MAIL_PORT=${MAIL_PORT}
MAIL_USERNAME=${MAIL_USERNAME}
MAIL_PASSWORD=${MAIL_PASSWORD}
MAIL_FROM_ADDRESS=${MAIL_FROM_ADDRESS}

S3_ENDPOINT=${S3_ENDPOINT}
S3_REGION=auto
S3_BUCKET=${S3_BUCKET}
S3_ACCESS_KEY=${S3_ACCESS_KEY}
S3_SECRET_KEY=${S3_SECRET_KEY}
S3_USE_PATH_STYLE=true

CAPACITY_DEFAULT_NODE_ID=node-1
CAPACITY_ADMISSION_PAUSED=${CAPACITY_ADMISSION_PAUSED}

ROADRUNNER_MAX_REQUEST_SIZE=16
EOF

chmod 600 "$ENV_FILE"
echo "Wrote $ENV_FILE with mode 600."

if command -v dig >/dev/null 2>&1; then
  echo "--- DNS Check for ${APP_DOMAIN} ---"
  dig +short A "$APP_DOMAIN" || true
fi

echo "Next steps:"
echo "  1. Confirm Cloudflare DNS A record points to this Oracle host."
echo "  2. Run: docker compose -f docker-compose.prod.yml up -d --build"
echo "  3. Complete docs/runbooks/evidence-gate.md before setting CAPACITY_ADMISSION_PAUSED=false."
