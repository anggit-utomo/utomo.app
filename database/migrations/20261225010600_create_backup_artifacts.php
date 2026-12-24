<?php

declare(strict_types=1);

use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Migration\Migration;

return new class extends Migration {
    public function up(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, <<<'SQL'
CREATE TABLE "backup_artifacts" (
    "id" VARCHAR(36) PRIMARY KEY,
    "tenant_id" VARCHAR(36) NOT NULL REFERENCES "tenants" ("id") ON DELETE RESTRICT,
    "database_resource_id" VARCHAR(36) NOT NULL,
    "generation" INTEGER NOT NULL CHECK ("generation" >= 1),
    "key_version" VARCHAR(32) NOT NULL,
    "destination" VARCHAR(32) NOT NULL,
    "object_key" VARCHAR(255) NOT NULL,
    "ciphertext_sha256" VARCHAR(64) NOT NULL,
    "byte_size" BIGINT NOT NULL CHECK ("byte_size" >= 0),
    "status" VARCHAR(24) NOT NULL CHECK ("status" IN ('pending', 'uploaded', 'verified', 'restored_verified', 'failed')),
    "restored_verified_at" TIMESTAMPTZ NULL,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY ("tenant_id", "database_resource_id", "generation")
        REFERENCES "database_resources" ("tenant_id", "id", "generation") ON DELETE RESTRICT
);
SQL);
        $this->execute($connection, 'CREATE INDEX "backup_artifacts_tenant_resource_idx" ON "backup_artifacts" ("tenant_id", "database_resource_id", "generation");');
    }

    public function down(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, 'DROP TABLE IF EXISTS "backup_artifacts";');
    }
};
