<?php

declare(strict_types=1);

namespace App\StudioSchema\Exception;

use Marko\Core\Exceptions\MarkoException;

class StudioSchemaException extends MarkoException
{
    public static function invalidIdentifier(string $identifier): self
    {
        return new self(
            message: sprintf('Invalid schema or table identifier: "%s".', $identifier),
            context: sprintf('identifier=%s', $identifier),
            suggestion: 'Use a valid identifier in a user schema.',
        );
    }

    public static function cascadeConfirmationRequired(string $schema, string $table): self
    {
        return new self(
            message: sprintf('Dropping "%s"."%s" with CASCADE requires explicit confirmation.', $schema, $table),
            context: sprintf('schema=%s; table=%s; mode=cascade', $schema, $table),
            suggestion: 'Run dependency preview first and explicitly confirm cascading removal.',
        );
    }

    public static function dependenciesBlockDrop(string $schema, string $table, int $fkCount, int $viewCount): self
    {
        return new self(
            message: sprintf(
                'Cannot drop "%s"."%s" in RESTRICT mode: %d foreign key(s) and %d view(s) depend on it.',
                $schema,
                $table,
                $fkCount,
                $viewCount,
            ),
            context: sprintf('schema=%s; table=%s; fk_count=%d; view_count=%d', $schema, $table, $fkCount, $viewCount),
            suggestion: 'Remove dependent objects first or review impact and explicitly confirm CASCADE.',
        );
    }
}
