<?php

declare(strict_types=1);

namespace App\StudioSql\Exception;

use Marko\Core\Exceptions\MarkoException;

class StudioSqlException extends MarkoException
{
    public static function emptyStatement(): self
    {
        return new self(
            message: 'SQL statement cannot be empty.',
            context: 'empty_sql',
            suggestion: 'Enter a single PostgreSQL statement to execute.',
        );
    }

    public static function multiStatementDenied(): self
    {
        return new self(
            message: 'Multi-statement SQL execution is disabled in beta to prevent ambiguous partial commits.',
            context: 'multi_statement_rejected',
            suggestion: 'Run one statement per execution.',
        );
    }

    public static function executionFailed(string $sqlState, string $mode, string $statementSha256): self
    {
        return new self(
            message: sprintf('SQL execution failed (SQLSTATE %s) in %s mode.', $sqlState, $mode),
            context: sprintf('sqlstate=%s; mode=%s; statement_sha256=%s', $sqlState, $mode, $statementSha256),
            suggestion: $sqlState === '25006'
                ? 'Switch explicitly to read_write mode to execute mutations.'
                : ($sqlState === '57014'
                    ? 'The query exceeded statement_timeout. Narrow your query or add an index.'
                    : 'Check your statement syntax and permissions on the active database.'),
        );
    }
}
