<?php

declare(strict_types=1);

namespace App\Audit\Contract;

interface AuditLoggerInterface
{
    /**
     * @param array<string, string|int|bool|null> $metadata
     */
    public function record(
        string $id,
        string $tenantId,
        ?string $principalId,
        string $action,
        string $targetType,
        ?string $targetId,
        ?int $targetGeneration,
        string $outcome,
        array $metadata = [],
    ): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listForTenant(string $tenantId, string $actorPrincipalId, int $limit = 50): array;

    /**
     * @param array<string, mixed> $metadata
     * @return array<string, string|int|bool|null>
     */
    public function assertAllowlistedMetadata(array $metadata): array;
}
