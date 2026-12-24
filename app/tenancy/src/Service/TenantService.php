<?php

declare(strict_types=1);

namespace App\Tenancy\Service;

use App\Tenancy\Exception\TenantAccessDeniedException;
use Marko\Database\Connection\ConnectionInterface;

class TenantService
{
    public function __construct(
        private readonly ConnectionInterface $connection,
    ) {}

    /**
     * @return array{tenant_id: string, project_id: string}
     */
    public function createPersonalTenantWithDefaultProject(
        string $tenantId,
        string $projectId,
        string $principalId,
        string $tenantName,
        string $projectName = 'Default',
    ): array {
        $this->connection->execute(
            'INSERT INTO "tenants" ("id", "kind", "name") VALUES (:id, :kind, :name)',
            ['id' => $tenantId, 'kind' => 'personal', 'name' => $tenantName],
        );

        $this->connection->execute(
            'INSERT INTO "memberships" ("tenant_id", "principal_id", "role") VALUES (:tenant_id, :principal_id, :role)',
            ['tenant_id' => $tenantId, 'principal_id' => $principalId, 'role' => 'owner'],
        );

        $this->connection->execute(
            'INSERT INTO "projects" ("id", "tenant_id", "name") VALUES (:id, :tenant_id, :name)',
            ['id' => $projectId, 'tenant_id' => $tenantId, 'name' => $projectName],
        );

        return [
            'tenant_id' => $tenantId,
            'project_id' => $projectId,
        ];
    }

    public function assertMembership(string $principalId, string $tenantId): void
    {
        $rows = $this->connection->query(
            'SELECT 1 FROM "memberships" WHERE "tenant_id" = :tenant_id AND "principal_id" = :principal_id LIMIT 1',
            ['tenant_id' => $tenantId, 'principal_id' => $principalId],
        );

        if ($rows === []) {
            throw TenantAccessDeniedException::notMember($principalId, $tenantId);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listProjectsForMember(string $principalId, string $tenantId): array
    {
        $this->assertMembership($principalId, $tenantId);

        return $this->connection->query(
            'SELECT "id", "tenant_id", "name", "created_at" FROM "projects" WHERE "tenant_id" = :tenant_id ORDER BY "created_at" ASC',
            ['tenant_id' => $tenantId],
        );
    }

    public function removeMember(string $tenantId, string $principalId): void
    {
        $this->connection->execute(
            'DELETE FROM "memberships" WHERE "tenant_id" = :tenant_id AND "principal_id" = :principal_id',
            ['tenant_id' => $tenantId, 'principal_id' => $principalId],
        );
    }
}
