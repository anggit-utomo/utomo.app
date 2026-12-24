<?php

declare(strict_types=1);

namespace App\Audit\Service;

use App\Audit\Exception\ForbiddenAuditMetadataException;
use Marko\Database\Connection\ConnectionInterface;

class AuditLogger
{
    /** @var list<string> */
    private const array FORBIDDEN_KEY_FRAGMENTS = [
        'password',
        'passwd',
        'secret',
        'token',
        'sql',
        'query',
        'row',
        'literal',
        'param',
        'credential',
        'card',
        'cvv',
        'private_key',
    ];

    /** @var list<string> */
    private const array ALLOWED_METADATA_KEYS = [
        'reason_code',
        'slot_number',
        'role',
        'kind',
        'method',
        'version',
        'generation',
        'status',
        'count',
        'verified',
        'project_id',
        'resource_id',
    ];

    public function __construct(
        private readonly ConnectionInterface $connection,
    ) {}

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
    ): void {
        $sanitized = $this->assertAllowlistedMetadata($metadata);

        $this->connection->execute(
            'INSERT INTO "audit_events" ("id", "tenant_id", "principal_id", "action", "target_type", "target_id", "target_generation", "outcome", "metadata_json") '
            . 'VALUES (:id, :tenant_id, :principal_id, :action, :target_type, :target_id, :target_generation, :outcome, :metadata_json)',
            [
                'id' => $id,
                'tenant_id' => $tenantId,
                'principal_id' => $principalId,
                'action' => $action,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'target_generation' => $targetGeneration,
                'outcome' => $outcome,
                'metadata_json' => json_encode($sanitized, JSON_THROW_ON_ERROR),
            ],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForTenant(string $tenantId, int $limit = 50): array
    {
        $bounded = max(1, min(200, $limit));

        return $this->connection->query(
            'SELECT "id", "tenant_id", "principal_id", "action", "target_type", "target_id", "target_generation", "outcome", "metadata_json", "created_at" '
            . 'FROM "audit_events" WHERE "tenant_id" = :tenant_id ORDER BY "created_at" DESC LIMIT ' . $bounded,
            ['tenant_id' => $tenantId],
        );
    }

    /**
     * @param array<string, mixed> $metadata
     * @return array<string, string|int|bool|null>
     */
    public function assertAllowlistedMetadata(array $metadata): array
    {
        $clean = [];

        foreach ($metadata as $key => $value) {
            $lower = strtolower((string) $key);

            foreach (self::FORBIDDEN_KEY_FRAGMENTS as $fragment) {
                if (str_contains($lower, $fragment)) {
                    throw ForbiddenAuditMetadataException::forbiddenKey((string) $key);
                }
            }

            if (!in_array($lower, self::ALLOWED_METADATA_KEYS, true)) {
                throw ForbiddenAuditMetadataException::nonAllowlistedKey((string) $key);
            }

            if (!is_scalar($value) && $value !== null) {
                throw ForbiddenAuditMetadataException::nonAllowlistedKey((string) $key);
            }

            $clean[(string) $key] = is_float($value) ? (string) $value : $value;
        }

        return $clean;
    }
}
