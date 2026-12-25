<?php

declare(strict_types=1);

namespace App\StudioExplorer\Exception;

use Marko\Core\Exceptions\MarkoException;

class StudioExplorerException extends MarkoException
{
    public static function invalidIdentifier(string $identifier): self
    {
        return new self(
            message: sprintf('Invalid schema or object identifier: "%s".', $identifier),
            context: sprintf('identifier=%s', $identifier),
            suggestion: 'Use a valid lowercase PostgreSQL identifier without system catalog prefixes.',
        );
    }

    public static function systemSchemaDenied(string $schema): self
    {
        return new self(
            message: sprintf('Access to internal PostgreSQL schema "%s" is denied in Studio Explorer.', $schema),
            context: sprintf('schema=%s', $schema),
            suggestion: 'Inspect user schemas such as "public".',
        );
    }
}
