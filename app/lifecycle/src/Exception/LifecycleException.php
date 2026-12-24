<?php

declare(strict_types=1);

namespace App\Lifecycle\Exception;

use Marko\Core\Exceptions\MarkoException;

class LifecycleException extends MarkoException
{
    public static function resourceNotFound(string $tenantId, string $resourceId, int $generation): self
    {
        return new self(
            message: 'Database resource was not found in the specified tenant.',
            context: sprintf('No database resource %s (generation %d) belongs to tenant %s.', $resourceId, $generation, $tenantId),
            suggestion: 'Verify the database resource ID, generation, and tenant scope.',
        );
    }

    public static function invalidTransition(string $resourceId, string $from, string $to): self
    {
        return new self(
            message: sprintf('Cannot transition database resource from "%s" to "%s".', $from, $to),
            context: sprintf('Database resource %s is currently in status "%s".', $resourceId, $from),
            suggestion: sprintf('Check the allowed lifecycle transitions before moving a resource from "%s" to "%s".', $from, $to),
        );
    }

    public static function reclamationFailed(string $resourceId, string $reason): self
    {
        return new self(
            message: 'Database resource reclamation could not be verified.',
            context: sprintf('Resource %s failed reclamation verification: %s', $resourceId, $reason),
            suggestion: 'Inspect tenant-plane catalogs (pg_database / pg_roles) before retrying.',
        );
    }
}
