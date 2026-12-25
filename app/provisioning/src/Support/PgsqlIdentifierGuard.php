<?php

declare(strict_types=1);

namespace App\Provisioning\Support;

use InvalidArgumentException;

/**
 * Shared PostgreSQL identifier and catalog-array helpers for Database Studio modules.
 */
class PgsqlIdentifierGuard
{
    private const string IDENTIFIER_PATTERN = '/^[a-zA-Z_][a-zA-Z0-9_]{0,62}$/';

    private const string CLUSTER_IDENTIFIER_PATTERN = '/^[a-z][a-z0-9_]{2,62}$/';

    /** @var list<string> */
    private const array BLOCKED_SCHEMAS = [
        'pg_catalog',
        'information_schema',
        'pg_toast',
    ];

    public static function assertClusterIdentifier(string $identifier): void
    {
        if (preg_match(self::CLUSTER_IDENTIFIER_PATTERN, $identifier) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid cluster PostgreSQL identifier: "%s".', $identifier));
        }
    }

    public static function assertValidIdentifier(string $identifier): void
    {
        if (preg_match(self::IDENTIFIER_PATTERN, $identifier) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid PostgreSQL identifier: "%s".', $identifier));
        }
    }

    public static function assertAllowedSchema(string $schema): void
    {
        self::assertValidIdentifier($schema);
        $lower = strtolower($schema);
        if (
            in_array($lower, self::BLOCKED_SCHEMAS, true)
            || str_starts_with($lower, 'pg_temp_')
            || str_starts_with($lower, 'pg_toast_temp_')
        ) {
            throw new InvalidArgumentException(sprintf('System schema "%s" is denied in Database Studio.', $schema));
        }
    }

    /**
     * Parses a PostgreSQL text[] literal such as "{id,email}" into a string list.
     *
     * @return list<string>
     */
    public static function parseTextArray(?string $rawArray): array
    {
        $trimmed = trim((string) ($rawArray ?? '{}'), '{}');
        if ($trimmed === '') {
            return [];
        }

        return array_values(array_map(
            static fn (string $item): string => trim($item, '"'),
            explode(',', $trimmed),
        ));
    }
}
