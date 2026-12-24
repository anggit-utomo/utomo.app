<?php

declare(strict_types=1);

namespace App\Audit\Exception;

use Marko\Core\Exceptions\MarkoException;

class ForbiddenAuditMetadataException extends MarkoException
{
    public static function forbiddenKey(string $key): self
    {
        return new self(
            message: sprintf('Audit metadata key "%s" is forbidden.', $key),
            context: 'Redacted audit events must never store raw SQL, rows, passwords, tokens, or secrets.',
            suggestion: 'Remove the forbidden key or pass only approved allowlisted metadata fields.',
        );
    }

    public static function nonAllowlistedKey(string $key): self
    {
        return new self(
            message: sprintf('Audit metadata key "%s" is not in the redaction allowlist.', $key),
            context: 'Only explicitly allowlisted scalar metadata keys may be written to audit_events.',
            suggestion: 'Use an approved key (e.g., reason_code, slot_number, role, kind, method) or extend the allowlist intentionally.',
        );
    }
}
