<?php

declare(strict_types=1);

namespace App\Provisioning\Contract;

interface ProvisioningCoordinatorInterface
{
    /**
     * @return array{
     *     http_status: int,
     *     replayed: bool,
     *     intent_id: string,
     *     database_resource_id: string,
     *     generation: int,
     *     status: string,
     *     safe_to_redispatch: bool
     * }
     */
    public function acceptProvisionRequest(
        string $tenantId,
        string $projectId,
        string $principalId,
        string $logicalName,
        string $idempotencyKey,
    ): array;

    /**
     * @return array{
     *     intent_id: string,
     *     database_resource_id: string,
     *     generation: int,
     *     intent_status: string,
     *     resource_status: string,
     *     safe_to_redispatch: bool,
     *     one_time_password?: string
     * }
     */
    public function executeProvisionIntent(string $intentId): array;
}
