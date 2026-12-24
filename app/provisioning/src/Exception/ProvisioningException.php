<?php

declare(strict_types=1);

namespace App\Provisioning\Exception;

use Marko\Core\Exceptions\MarkoException;
use Throwable;

class ProvisioningException extends MarkoException
{
    public function __construct(
        string $message,
        string $context,
        string $suggestion,
        public readonly int $httpStatus = 422,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            message: $message,
            context: $context,
            suggestion: $suggestion,
            previous: $previous,
        );
    }

    public static function idempotencyConflict(string $action): self
    {
        return new self(
            message: 'Idempotency-Key was already used with a different request payload (409 Conflict).',
            context: sprintf('Action "%s" received a conflicting payload fingerprint for an existing Idempotency-Key.', $action),
            suggestion: 'Generate a new Idempotency-Key for a different request or retry with the exact original payload.',
            httpStatus: 409,
        );
    }

    public static function invalidIdempotencyKey(): self
    {
        return new self(
            message: 'A non-empty Idempotency-Key (max 128 characters) is required.',
            context: 'Provisioning requests must supply a stable Idempotency-Key for safe replay.',
            suggestion: 'Provide an Idempotency-Key header between 1 and 128 characters.',
            httpStatus: 400,
        );
    }

    public static function invalidLogicalName(string $logicalName): self
    {
        return new self(
            message: sprintf('Invalid database logical name "%s".', $logicalName),
            context: 'Logical names must start with a lowercase letter and contain only lowercase letters, digits, or hyphens (3–48 chars).',
            suggestion: 'Choose a name such as "app-db" or "analytics-prod".',
            httpStatus: 422,
        );
    }

    public static function invalidIdentifier(string $identifier): self
    {
        return new self(
            message: sprintf('Invalid PostgreSQL identifier "%s".', $identifier),
            context: 'Generated database and role names must match ^[a-z][a-z0-9_]{2,62}$.',
            suggestion: 'Ensure provisioning identifier generators produce lowercase alphanumeric/underscore names.',
            httpStatus: 422,
        );
    }

    public static function projectNotFound(string $tenantId, string $projectId): self
    {
        return new self(
            message: 'Project was not found in the specified tenant.',
            context: sprintf('Project %s does not belong to tenant %s.', $projectId, $tenantId),
            suggestion: 'Verify the project ID and tenant scope before requesting a database.',
            httpStatus: 404,
        );
    }

    public static function databaseResourceNotFound(string $tenantId, string $resourceId, int $generation): self
    {
        return new self(
            message: 'Database resource was not found in the specified tenant.',
            context: sprintf(
                'No database resource %s (generation %d) belongs to tenant %s.',
                $resourceId,
                $generation,
                $tenantId,
            ),
            suggestion: 'Verify the database resource ID, generation, and tenant scope.',
            httpStatus: 404,
        );
    }

    public static function intentNotFound(string $intentId): self
    {
        return new self(
            message: 'Operation intent was not found.',
            context: sprintf('No operation intent exists with ID %s.', $intentId),
            suggestion: 'Verify the operation intent ID returned by the provisioning endpoint.',
            httpStatus: 404,
        );
    }

    public static function notSafeToRedispatch(string $intentId, string $status, bool $safeToRedispatch): self
    {
        return new self(
            message: 'Operation intent cannot be redispatched automatically.',
            context: sprintf(
                'Intent %s is in status "%s" with safe_to_redispatch = %s.',
                $intentId,
                $status,
                $safeToRedispatch ? 'true' : 'false',
            ),
            suggestion: 'Inspect the tenant-plane state and reconcile manually before issuing a new intent.',
            httpStatus: 409,
        );
    }

    public static function ambiguousOutcome(string $intentId, string $reason): self
    {
        return new self(
            message: 'Provisioning outcome is unknown; automatic retry is blocked.',
            context: sprintf('Intent %s encountered an ambiguous driver failure: %s', $intentId, $reason),
            suggestion: 'Reconcile the database resource state explicitly before creating or retrying operations.',
            httpStatus: 500,
        );
    }

    public static function driverFailure(string $operation, ?Throwable $previous = null, ?string $sanitizedContext = null): self
    {
        return new self(
            message: sprintf('Provisioning driver operation "%s" failed.', $operation),
            context: $sanitizedContext ?? $previous?->getMessage() ?? 'Driver operation failed.',
            suggestion: 'Inspect tenant-plane PostgreSQL health and credentials before retrying.',
            httpStatus: 500,
            previous: $sanitizedContext === null ? $previous : null,
        );
    }
}
