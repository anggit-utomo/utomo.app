<?php

declare(strict_types=1);

use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Migration\Migration;

return new class extends Migration {
    public function up(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, <<<'SQL'
CREATE TABLE "principals" (
    "id" VARCHAR(36) PRIMARY KEY,
    "email" VARCHAR(320) NOT NULL,
    "password_hash" TEXT NOT NULL,
    "email_verified_at" TIMESTAMPTZ NULL,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
SQL);
        $this->execute($connection, 'CREATE UNIQUE INDEX "principals_email_lower_unique" ON "principals" (LOWER("email"));');

        $this->execute($connection, <<<'SQL'
CREATE TABLE "principal_sessions" (
    "session_id" VARCHAR(128) PRIMARY KEY REFERENCES "sessions" ("id") ON DELETE CASCADE,
    "principal_id" VARCHAR(36) NOT NULL REFERENCES "principals" ("id") ON DELETE CASCADE,
    "expires_at" TIMESTAMPTZ NOT NULL,
    "revoked_at" TIMESTAMPTZ NULL,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
SQL);
        $this->execute($connection, 'CREATE INDEX "principal_sessions_principal_id_idx" ON "principal_sessions" ("principal_id");');

        $this->execute($connection, <<<'SQL'
CREATE TABLE "tenants" (
    "id" VARCHAR(36) PRIMARY KEY,
    "kind" VARCHAR(16) NOT NULL CHECK ("kind" IN ('personal', 'organization')),
    "name" VARCHAR(120) NOT NULL,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
SQL);

        $this->execute($connection, <<<'SQL'
CREATE TABLE "memberships" (
    "tenant_id" VARCHAR(36) NOT NULL REFERENCES "tenants" ("id") ON DELETE CASCADE,
    "principal_id" VARCHAR(36) NOT NULL REFERENCES "principals" ("id") ON DELETE CASCADE,
    "role" VARCHAR(16) NOT NULL CHECK ("role" IN ('owner', 'admin', 'member')),
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ("tenant_id", "principal_id")
);
SQL);

        $this->execute($connection, <<<'SQL'
CREATE FUNCTION prevent_last_owner_removal()
RETURNS TRIGGER AS $$
BEGIN
    IF OLD."role" = 'owner' AND (
        TG_OP = 'DELETE'
        OR NEW."role" <> 'owner'
        OR NEW."tenant_id" <> OLD."tenant_id"
    ) THEN
        -- Lock the parent tenant row to serialize concurrent owner removals under READ COMMITTED.
        PERFORM 1 FROM "tenants" WHERE "id" = OLD."tenant_id" FOR UPDATE;
        IF FOUND THEN
            IF NOT EXISTS (
                SELECT 1
                FROM "memberships"
                WHERE "tenant_id" = OLD."tenant_id"
                  AND "principal_id" <> OLD."principal_id"
                  AND "role" = 'owner'
            ) THEN
                RAISE EXCEPTION 'Cannot remove or demote the last owner of tenant %', OLD."tenant_id"
                    USING ERRCODE = 'check_violation';
            END IF;
        END IF;
    END IF;

    IF TG_OP = 'DELETE' THEN
        RETURN OLD;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        $this->execute($connection, <<<'SQL'
CREATE TRIGGER "memberships_prevent_last_owner_removal"
BEFORE DELETE OR UPDATE OF "role", "tenant_id" ON "memberships"
FOR EACH ROW
EXECUTE FUNCTION prevent_last_owner_removal();
SQL);

        $this->execute($connection, <<<'SQL'
CREATE TABLE "projects" (
    "id" VARCHAR(36) PRIMARY KEY,
    "tenant_id" VARCHAR(36) NOT NULL REFERENCES "tenants" ("id") ON DELETE CASCADE,
    "name" VARCHAR(120) NOT NULL,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE ("tenant_id", "id")
);
SQL);
        $this->execute($connection, 'CREATE INDEX "projects_tenant_id_idx" ON "projects" ("tenant_id");');

        $this->execute($connection, <<<'SQL'
CREATE TABLE "founding50_allocations" (
    "id" VARCHAR(36) PRIMARY KEY,
    "principal_id" VARCHAR(36) NOT NULL UNIQUE REFERENCES "principals" ("id") ON DELETE RESTRICT,
    "tenant_id" VARCHAR(36) NOT NULL REFERENCES "tenants" ("id") ON DELETE RESTRICT,
    "slot_number" INTEGER NOT NULL UNIQUE CHECK ("slot_number" BETWEEN 1 AND 50),
    "benefit_started_at" TIMESTAMPTZ NULL,
    "benefit_expires_at" TIMESTAMPTZ NULL,
    "status" VARCHAR(20) NOT NULL CHECK ("status" IN ('reserved', 'active', 'expired_grace')),
    "consented_at" TIMESTAMPTZ NOT NULL,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY ("tenant_id", "principal_id") REFERENCES "memberships" ("tenant_id", "principal_id") ON DELETE RESTRICT
);
SQL);

        $this->execute($connection, <<<'SQL'
CREATE TABLE "database_resources" (
    "id" VARCHAR(36) PRIMARY KEY,
    "tenant_id" VARCHAR(36) NOT NULL REFERENCES "tenants" ("id") ON DELETE RESTRICT,
    "project_id" VARCHAR(36) NOT NULL,
    "logical_name" VARCHAR(64) NOT NULL,
    "db_name" VARCHAR(63) NOT NULL,
    "role_name" VARCHAR(63) NOT NULL,
    "generation" INTEGER NOT NULL CHECK ("generation" >= 1),
    "status" VARCHAR(20) NOT NULL CHECK ("status" IN ('provisioning', 'ready', 'unknown', 'suspended', 'deleted')),
    "activated_at" TIMESTAMPTZ NULL,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY ("tenant_id", "project_id") REFERENCES "projects" ("tenant_id", "id") ON DELETE RESTRICT,
    UNIQUE ("id", "generation"),
    UNIQUE ("tenant_id", "id", "generation"),
    UNIQUE ("db_name", "generation"),
    UNIQUE ("role_name", "generation")
);
SQL);
        $this->execute($connection, 'CREATE INDEX "database_resources_tenant_project_idx" ON "database_resources" ("tenant_id", "project_id");');

        $this->execute($connection, <<<'SQL'
CREATE TABLE "credential_refs" (
    "id" VARCHAR(36) PRIMARY KEY,
    "database_resource_id" VARCHAR(36) NOT NULL,
    "generation" INTEGER NOT NULL CHECK ("generation" >= 1),
    "version" INTEGER NOT NULL CHECK ("version" >= 1),
    "revoked_at" TIMESTAMPTZ NULL,
    "revocation_verified_at" TIMESTAMPTZ NULL,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY ("database_resource_id", "generation") REFERENCES "database_resources" ("id", "generation") ON DELETE RESTRICT,
    UNIQUE ("database_resource_id", "generation", "version")
);
SQL);

        $this->execute($connection, <<<'SQL'
CREATE TABLE "operation_intents" (
    "id" VARCHAR(36) PRIMARY KEY,
    "tenant_id" VARCHAR(36) NOT NULL REFERENCES "tenants" ("id") ON DELETE RESTRICT,
    "principal_id" VARCHAR(36) NOT NULL REFERENCES "principals" ("id") ON DELETE RESTRICT,
    "action" VARCHAR(80) NOT NULL,
    "target_resource_id" VARCHAR(36) NULL,
    "target_generation" INTEGER NULL CHECK ("target_generation" IS NULL OR "target_generation" >= 1),
    "status" VARCHAR(24) NOT NULL CHECK ("status" IN ('accepted', 'in_progress', 'succeeded', 'failed', 'outcome_unknown')),
    "safe_to_redispatch" BOOLEAN NOT NULL DEFAULT FALSE,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY ("tenant_id", "target_resource_id", "target_generation")
        REFERENCES "database_resources" ("tenant_id", "id", "generation") ON DELETE RESTRICT
);
SQL);
        $this->execute($connection, 'CREATE INDEX "operation_intents_tenant_status_idx" ON "operation_intents" ("tenant_id", "status");');

        $this->execute($connection, <<<'SQL'
CREATE TABLE "idempotency_records" (
    "tenant_id" VARCHAR(36) NOT NULL REFERENCES "tenants" ("id") ON DELETE RESTRICT,
    "principal_id" VARCHAR(36) NOT NULL REFERENCES "principals" ("id") ON DELETE RESTRICT,
    "action" VARCHAR(80) NOT NULL,
    "key_digest" VARCHAR(64) NOT NULL,
    "payload_fingerprint" VARCHAR(64) NOT NULL,
    "operation_intent_id" VARCHAR(36) NOT NULL REFERENCES "operation_intents" ("id") ON DELETE RESTRICT,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ("tenant_id", "principal_id", "action", "key_digest")
);
SQL);

        $this->execute($connection, <<<'SQL'
CREATE TABLE "outcome_evidences" (
    "id" VARCHAR(36) PRIMARY KEY,
    "operation_intent_id" VARCHAR(36) NULL REFERENCES "operation_intents" ("id") ON DELETE RESTRICT,
    "database_resource_id" VARCHAR(36) NOT NULL,
    "generation" INTEGER NOT NULL CHECK ("generation" >= 1),
    "evidence_type" VARCHAR(32) NOT NULL CHECK ("evidence_type" IN ('provision_verified', 'external_activation', 'revocation_verified')),
    "summary_json" JSONB NOT NULL,
    "observed_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY ("database_resource_id", "generation") REFERENCES "database_resources" ("id", "generation") ON DELETE RESTRICT
);
SQL);
        $this->execute($connection, <<<'SQL'
CREATE UNIQUE INDEX "outcome_evidences_unique_external_activation"
    ON "outcome_evidences" ("database_resource_id", "generation")
    WHERE "evidence_type" = 'external_activation';
SQL);

        $this->execute($connection, <<<'SQL'
CREATE TABLE "audit_events" (
    "id" VARCHAR(36) PRIMARY KEY,
    "tenant_id" VARCHAR(36) NOT NULL REFERENCES "tenants" ("id") ON DELETE RESTRICT,
    "principal_id" VARCHAR(36) NULL REFERENCES "principals" ("id") ON DELETE RESTRICT,
    "action" VARCHAR(80) NOT NULL,
    "target_type" VARCHAR(40) NOT NULL,
    "target_id" VARCHAR(36) NULL,
    "target_generation" INTEGER NULL CHECK ("target_generation" IS NULL OR "target_generation" >= 1),
    "outcome" VARCHAR(32) NOT NULL,
    "metadata_json" JSONB NOT NULL DEFAULT '{}'::jsonb,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
SQL);
        $this->execute($connection, 'CREATE INDEX "audit_events_tenant_created_idx" ON "audit_events" ("tenant_id", "created_at" DESC);');
    }

    public function down(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, 'DROP TABLE IF EXISTS "audit_events";');
        $this->execute($connection, 'DROP TABLE IF EXISTS "outcome_evidences";');
        $this->execute($connection, 'DROP TABLE IF EXISTS "idempotency_records";');
        $this->execute($connection, 'DROP TABLE IF EXISTS "operation_intents";');
        $this->execute($connection, 'DROP TABLE IF EXISTS "credential_refs";');
        $this->execute($connection, 'DROP TABLE IF EXISTS "database_resources";');
        $this->execute($connection, 'DROP TABLE IF EXISTS "founding50_allocations";');
        $this->execute($connection, 'DROP TABLE IF EXISTS "projects";');
        $this->execute($connection, 'DROP TRIGGER IF EXISTS "memberships_prevent_last_owner_removal" ON "memberships";');
        $this->execute($connection, 'DROP FUNCTION IF EXISTS prevent_last_owner_removal();');
        $this->execute($connection, 'DROP TABLE IF EXISTS "memberships";');
        $this->execute($connection, 'DROP TABLE IF EXISTS "tenants";');
        $this->execute($connection, 'DROP TABLE IF EXISTS "principal_sessions";');
        $this->execute($connection, 'DROP TABLE IF EXISTS "principals";');
    }
};
