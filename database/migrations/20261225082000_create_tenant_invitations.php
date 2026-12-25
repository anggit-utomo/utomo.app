<?php

declare(strict_types=1);

use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Migration\Migration;

return new class extends Migration {
    public function up(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, <<<'SQL'
CREATE TABLE "tenant_invitations" (
    "id" VARCHAR(36) PRIMARY KEY,
    "tenant_id" VARCHAR(36) NOT NULL REFERENCES "tenants" ("id") ON DELETE CASCADE,
    "invited_email" VARCHAR(320) NOT NULL,
    "role" VARCHAR(16) NOT NULL CHECK ("role" IN ('admin', 'member')),
    "token_hash" CHAR(64) NOT NULL UNIQUE,
    "invited_by" VARCHAR(36) NOT NULL REFERENCES "principals" ("id") ON DELETE RESTRICT,
    "expires_at" TIMESTAMPTZ NOT NULL,
    "accepted_at" TIMESTAMPTZ NULL,
    "accepted_by" VARCHAR(36) NULL REFERENCES "principals" ("id") ON DELETE RESTRICT,
    "revoked_at" TIMESTAMPTZ NULL,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
SQL);
        $this->execute($connection, 'CREATE INDEX "tenant_invitations_tenant_id_idx" ON "tenant_invitations" ("tenant_id");');
        $this->execute($connection, 'CREATE INDEX "tenant_invitations_email_lower_idx" ON "tenant_invitations" (LOWER("invited_email"));');
    }

    public function down(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, 'DROP TABLE IF EXISTS "tenant_invitations";');
    }
};
