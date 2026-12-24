<?php

declare(strict_types=1);

namespace App\Audit\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Audit\Contract\MembershipCheckerInterface;
use App\Audit\Exception\ForbiddenAuditMetadataException;
use Marko\Core\Support\JsonEncoder;
use Marko\Database\Connection\ConnectionInterface;

class AuditLogger implements AuditLoggerInterface
{
    private const int MAX_STRING_VALUE_LENGTH = 256;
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
        private readonly MembershipCheckerInterface $membershipChecker,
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
                'metadata_json' => JsonEncoder::encode($sanitized),
            ],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForTenant(string $tenantId, string $actorPrincipalId, int $limit = 50): array
    {
        $this->membershipChecker->assertMembership($actorPrincipalId, $tenantId);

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

            if (!is_string($value) && !is_int($value) && !is_bool($value) && $value !== null) {
                throw ForbiddenAuditMetadataException::invalidValueType((string) $key);
            }

            if (is_string($value) && mb_strlen($value) > self::MAX_STRING_VALUE_LENGTH) {
                throw ForbiddenAuditMetadataException::valueTooLong((string) $key, self::MAX_STRING_VALUE_LENGTH);
            }

            if (array_key_exists($lower, $clean)) {
                throw ForbiddenAuditMetadataException::duplicateKey($lower);
            }

            $clean[$lower] = $value;
        }

        return $clean;
    }
}
