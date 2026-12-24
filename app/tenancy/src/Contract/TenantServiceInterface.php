<?php

declare(strict_types=1);

namespace App\Tenancy\Contract;

interface TenantServiceInterface
{
    /**
     * @return array{tenant_id: string, project_id: string}
     */
    public function createPersonalTenantWithDefaultProject(
        string $tenantId,
        string $projectId,
        string $principalId,
        string $tenantName,
        string $projectName = 'Default',
    ): array;

    public function assertMembership(string $principalId, string $tenantId): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listProjectsForMember(string $principalId, string $tenantId): array;

    public function removeMember(string $actorPrincipalId, string $tenantId, string $principalId): void;
}
