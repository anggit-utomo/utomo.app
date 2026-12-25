<?php

declare(strict_types=1);

namespace App\StudioData\Exception;

use Marko\Core\Exceptions\MarkoException;

class StudioDataException extends MarkoException
{
    public static function invalidIdentifier(string $identifier): self
    {
        return new self(
            message: sprintf('Invalid identifier in Data Browser: "%s".', $identifier),
            context: sprintf('identifier=%s', $identifier),
            suggestion: 'Use valid schema, table, and column identifiers.',
        );
    }

    public static function readOnlyNoStableKey(string $schema, string $table): self
    {
        return new self(
            message: sprintf('Table "%s"."%s" is read-only in Data Browser: no verified primary key or non-nullable unique key.', $schema, $table),
            context: sprintf('schema=%s; table=%s', $schema, $table),
            suggestion: 'Add a PRIMARY KEY or non-nullable UNIQUE constraint, or use SQL Workspace explicitly.',
        );
    }

    public static function missingKeyColumns(string $schema, string $table): self
    {
        return new self(
            message: sprintf('Missing required unique key values for mutation on "%s"."%s".', $schema, $table),
            context: sprintf('schema=%s; table=%s', $schema, $table),
            suggestion: 'Provide every column of the verified unique row key.',
        );
    }

    public static function emptyPayload(): self
    {
        return new self(
            message: 'Mutation payload cannot be empty.',
            context: 'empty_values',
            suggestion: 'Provide at least one column value.',
        );
    }
}
