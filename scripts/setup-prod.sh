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
if [[ ! "$APP_DOMAIN" =~ ^[a-zA-Z0-9]([a-zA-Z0-9.-]*[a-zA-Z0-9])?$ || "$APP_DOMAIN" != *.* ]]; then
  echo "ERROR: APP_DOMAIN must be a valid domain name (e.g., app.utomo.app)." >&2
  exit 1
fi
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
CAPACITY_ADMISSION_PAUSED="$(prompt_value 'Start with CAPACITY_ADMISSION_PAUSED (true|false)' 'true')"
if [[ "$CAPACITY_ADMISSION_PAUSED" != "true" && "$CAPACITY_ADMISSION_PAUSED" != "false" ]]; then
  echo "ERROR: CAPACITY_ADMISSION_PAUSED must be 'true' or 'false'." >&2
  exit 1
fi

if [[ ! "$TENANT_ADMIN_DB_PORT" =~ ^[0-9]+$ || "$TENANT_ADMIN_DB_PORT" -lt 1 || "$TENANT_ADMIN_DB_PORT" -gt 65535 ]]; then
  echo "ERROR: TENANT_ADMIN_DB_PORT must be a valid TCP port (1-65535)." >&2
  exit 1
fi

if [[ ! "$MAIL_PORT" =~ ^[0-9]+$ || "$MAIL_PORT" -lt 1 || "$MAIL_PORT" -gt 65535 ]]; then
  echo "ERROR: MAIL_PORT must be a valid TCP port (1-65535)." >&2
  exit 1
fi

if [[ ! "$S3_ENDPOINT" =~ ^https:// ]]; then
  echo "ERROR: S3_ENDPOINT must start with https:// in production." >&2
  exit 1
fi

quote_env() {
  local val="$1"
  printf "'%s'" "$val"
}

for _var_name in APP_DOMAIN APP_URL CONTROL_DB_DATABASE CONTROL_DB_USER CONTROL_DB_PASSWORD TENANT_ADMIN_DB_HOST TENANT_ADMIN_DB_USER TENANT_ADMIN_DB_PASSWORD STUDIO_AGENT_DB_USER STUDIO_AGENT_DB_PASSWORD REDIS_PASSWORD ENCRYPTION_KEY URL_SIGNING_KEY BACKUP_ENCRYPTION_KEY MAIL_HOST MAIL_USERNAME MAIL_PASSWORD MAIL_FROM_ADDRESS S3_ENDPOINT S3_BUCKET S3_ACCESS_KEY S3_SECRET_KEY; do
  _var_val="${!_var_name}"
  if [[ "$_var_val" == *"'"* ]]; then
    echo "ERROR: ${_var_name} cannot contain single quotes (') due to Docker Compose env parsing." >&2
    exit 1
  fi
done

umask 077
cat > "$ENV_FILE" <<EOF
APP_ENV=production
APP_DEBUG=false
APP_DOMAIN=$(quote_env "$APP_DOMAIN")
APP_URL=$(quote_env "$APP_URL")
LOG_HANDLERS=stream

ENCRYPTION_KEY=$(quote_env "$ENCRYPTION_KEY")
URL_SIGNING_KEY=$(quote_env "$URL_SIGNING_KEY")
BACKUP_ENCRYPTION_KEY=$(quote_env "$BACKUP_ENCRYPTION_KEY")

CONTROL_DB_HOST=control_plane_pg
CONTROL_DB_PORT=5432
CONTROL_DB_DATABASE=$(quote_env "$CONTROL_DB_DATABASE")
CONTROL_DB_USER=$(quote_env "$CONTROL_DB_USER")
CONTROL_DB_PASSWORD=$(quote_env "$CONTROL_DB_PASSWORD")

TENANT_ADMIN_DB_HOST=$(quote_env "$TENANT_ADMIN_DB_HOST")
TENANT_ADMIN_DB_PORT=${TENANT_ADMIN_DB_PORT}
TENANT_ADMIN_DB_DATABASE=postgres
TENANT_ADMIN_DB_USER=$(quote_env "$TENANT_ADMIN_DB_USER")
TENANT_ADMIN_DB_PASSWORD=$(quote_env "$TENANT_ADMIN_DB_PASSWORD")

STUDIO_AGENT_DB_HOST=$(quote_env "$TENANT_ADMIN_DB_HOST")
STUDIO_AGENT_DB_PORT=${TENANT_ADMIN_DB_PORT}
STUDIO_AGENT_DB_USER=$(quote_env "$STUDIO_AGENT_DB_USER")
STUDIO_AGENT_DB_PASSWORD=$(quote_env "$STUDIO_AGENT_DB_PASSWORD")
STUDIO_APPLICATION_NAME=utomo-studio

ACTIVATION_EXCLUDED_ROLES=utomo_tenant_admin,utomo_control_probe,utomo_studio_agent
ACTIVATION_EXCLUDED_APPS=utomo-control-plane,utomo-health-probe,utomo-studio

REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=$(quote_env "$REDIS_PASSWORD")
REDIS_DATABASE=0

MAIL_HOST=$(quote_env "$MAIL_HOST")
MAIL_PORT=${MAIL_PORT}
MAIL_USERNAME=$(quote_env "$MAIL_USERNAME")
MAIL_PASSWORD=$(quote_env "$MAIL_PASSWORD")
MAIL_FROM_ADDRESS=$(quote_env "$MAIL_FROM_ADDRESS")

S3_ENDPOINT=$(quote_env "$S3_ENDPOINT")
S3_REGION=auto
S3_BUCKET=$(quote_env "$S3_BUCKET")
S3_ACCESS_KEY=$(quote_env "$S3_ACCESS_KEY")
S3_SECRET_KEY=$(quote_env "$S3_SECRET_KEY")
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
echo "  2. Run: docker compose --env-file .env.production -f docker-compose.prod.yml up -d --build --wait"
echo "  3. Verify: docker compose --env-file .env.production -f docker-compose.prod.yml ps"
echo "  4. Complete docs/runbooks/evidence-gate.md before setting CAPACITY_ADMISSION_PAUSED=false."
