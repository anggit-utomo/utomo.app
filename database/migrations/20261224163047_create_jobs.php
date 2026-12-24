<?php

declare(strict_types=1);

use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Migration\Migration;

return new class extends Migration {
    public function up(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, 'CREATE TABLE "jobs" (
    "id" VARCHAR(36) PRIMARY KEY,
    "queue" VARCHAR(255) NOT NULL DEFAULT \'default\',
    "payload" TEXT NOT NULL,
    "attempts" INTEGER NOT NULL DEFAULT 0,
    "reserved_at" TIMESTAMP,
    "available_at" TIMESTAMP NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);');

        $this->execute($connection, 'CREATE INDEX "jobs_queue_available_at_index" ON "jobs" ("queue", "available_at");');
    }

    public function down(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, 'DROP TABLE "jobs";');
    }
};
