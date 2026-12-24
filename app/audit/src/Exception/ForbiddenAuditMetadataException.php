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

    public static function invalidValueType(string $key): self
    {
        return new self(
            message: sprintf('Audit metadata key "%s" has an unsupported value type.', $key),
            context: 'Only string, int, bool, or null values are permitted in audit metadata.',
            suggestion: 'Convert or omit unsupported types such as floats, arrays, or objects.',
        );
    }

    public static function duplicateKey(string $key): self
    {
        return new self(
            message: sprintf('Audit metadata key "%s" is duplicated after normalization.', $key),
            context: 'Audit metadata keys are normalized to lowercase to prevent collisions.',
            suggestion: 'Provide each metadata key only once in lowercase.',
        );
    }

    public static function valueTooLong(string $key, int $maxLength): self
    {
        return new self(
            message: sprintf('Audit metadata value for key "%s" exceeds %d characters.', $key, $maxLength),
            context: 'Redacted audit metadata strings are bounded to prevent accidental payload leaks.',
            suggestion: sprintf('Shorten the value for "%s" to at most %d characters.', $key, $maxLength),
        );
    }
}
