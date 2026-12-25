<?php

declare(strict_types=1);

namespace App\Provisioning\Exception;

use Marko\Core\Exceptions\MarkoException;

class StudioConnectionException extends MarkoException
{
    public static function resourceUnavailable(string $resourceId, int $generation, string $reason): self
    {
        return new self(
            message: sprintf('Database resource "%s" (generation %d) is unavailable for Studio access: %s', $resourceId, $generation, $reason),
            context: sprintf('database_resource_id=%s; generation=%d; reason=%s', $resourceId, $generation, $reason),
            suggestion: 'Verify the resource belongs to your tenant, matches the current generation, and is in ready status.',
        );
    }

    public static function agentPasswordMissing(): self
    {
        return new self(
            message: 'STUDIO_AGENT_DB_PASSWORD is not configured.',
            context: 'config_key=studio.agent.password',
            suggestion: 'Set STUDIO_AGENT_DB_PASSWORD in your environment before opening Database Studio.',
        );
    }

    public static function invalidIdentifier(string $identifier): self
    {
        return new self(
            message: sprintf('Invalid PostgreSQL identifier for Studio connection: "%s".', $identifier),
            context: sprintf('identifier=%s', $identifier),
            suggestion: 'Only lowercase alphanumeric PostgreSQL identifiers with underscores are allowed.',
        );
    }
}
