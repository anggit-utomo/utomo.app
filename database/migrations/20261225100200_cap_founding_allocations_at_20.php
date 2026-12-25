<?php

declare(strict_types=1);

use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Migration\Migration;

return new class extends Migration {
    public function up(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, 'ALTER TABLE "founding50_allocations" DROP CONSTRAINT IF EXISTS "founding50_allocations_slot_number_check";');
        $this->execute($connection, 'ALTER TABLE "founding50_allocations" ADD CONSTRAINT "founding50_allocations_slot_number_check" CHECK ("slot_number" BETWEEN 1 AND 20);');
    }

    public function down(
        ConnectionInterface $connection,
    ): void {
        $this->execute($connection, 'ALTER TABLE "founding50_allocations" DROP CONSTRAINT IF EXISTS "founding50_allocations_slot_number_check";');
        $this->execute($connection, 'ALTER TABLE "founding50_allocations" ADD CONSTRAINT "founding50_allocations_slot_number_check" CHECK ("slot_number" BETWEEN 1 AND 50);');
    }
};
