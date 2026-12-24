<?php

declare(strict_types=1);

use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Migration\Migration;

return new class extends Migration {
    public function up(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, 'CREATE TABLE "sessions" (
    "id" VARCHAR(128) PRIMARY KEY,
    "payload" TEXT NOT NULL,
    "last_activity" INTEGER NOT NULL
);');
    }

    public function down(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, 'DROP TABLE "sessions";');
    }
};
