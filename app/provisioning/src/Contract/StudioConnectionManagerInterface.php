<?php

declare(strict_types=1);

namespace App\Provisioning\Contract;

use PDO;

interface StudioConnectionManagerInterface
{
    /**
     * Opens a scoped non-superuser tenant connection (`utomo_studio_agent` + `NOINHERIT` + `SET ROLE`)
     * after verifying membership, ownership, `status = ready`, and matching `generation`.
     *
     * @template T
     * @param callable(PDO $pdo, array{id: string, tenant_id: string, logical_name: string, db_name: string, role_name: string, generation: int} $resource): T $callback
     * @return T
     */
    public function withTenantConnection(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        callable $callback,
    ): mixed;
}
