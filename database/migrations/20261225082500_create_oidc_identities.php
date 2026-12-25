<?php

declare(strict_types=1);

use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Migration\Migration;

return new class extends Migration {
    public function up(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, <<<'SQL'
CREATE TABLE "oidc_identities" (
    "id" VARCHAR(36) PRIMARY KEY,
    "principal_id" VARCHAR(36) NOT NULL REFERENCES "principals" ("id") ON DELETE CASCADE,
    "provider" VARCHAR(32) NOT NULL CHECK ("provider" IN ('github', 'google')),
    "provider_subject" VARCHAR(255) NOT NULL,
    "provider_email" VARCHAR(320) NOT NULL,
    "email_verified" BOOLEAN NOT NULL DEFAULT FALSE,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE ("provider", "provider_subject")
);
SQL);
        $this->execute($connection, 'CREATE INDEX "oidc_identities_principal_id_idx" ON "oidc_identities" ("principal_id");');
    }

    public function down(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, 'DROP TABLE IF EXISTS "oidc_identities";');
    }
};
