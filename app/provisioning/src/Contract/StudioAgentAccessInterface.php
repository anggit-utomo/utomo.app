<?php

declare(strict_types=1);

namespace App\Provisioning\Contract;

/**
 * Manages PostgreSQL grants for the dedicated non-superuser Studio agent role (ADR 0008).
 */
interface StudioAgentAccessInterface
{
    public function ensureStudioAgentRole(string $agentRole, string $agentPassword): void;

    public function grantStudioAgent(string $dbName, string $tenantRole, string $agentRole): void;

    public function revokeStudioAgent(string $dbName, string $tenantRole, string $agentRole): void;
}
