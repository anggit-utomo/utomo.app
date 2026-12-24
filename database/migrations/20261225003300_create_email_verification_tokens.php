<?php

declare(strict_types=1);

use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Migration\Migration;

return new class extends Migration {
    public function up(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, <<<'SQL'
CREATE TABLE "email_verification_tokens" (
    "id" VARCHAR(36) PRIMARY KEY,
    "principal_id" VARCHAR(36) NOT NULL REFERENCES "principals" ("id") ON DELETE CASCADE,
    "token_digest" VARCHAR(64) NOT NULL UNIQUE,
    "expires_at" TIMESTAMPTZ NOT NULL,
    "used_at" TIMESTAMPTZ NULL,
    "created_at" TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
SQL);
        $this->execute($connection, 'CREATE INDEX "email_verification_tokens_principal_id_idx" ON "email_verification_tokens" ("principal_id");');
    }

    public function down(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, 'DROP TABLE IF EXISTS "email_verification_tokens";');
    }
};
