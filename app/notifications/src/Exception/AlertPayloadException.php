<?php

declare(strict_types=1);

namespace App\Notifications\Exception;

use Marko\Core\Exceptions\MarkoException;

class AlertPayloadException extends MarkoException
{
    public static function forbiddenKey(string $key): self
    {
        return new self(
            message: sprintf('Alert context key "%s" is forbidden.', $key),
            context: 'Operational alerts must never include passwords, tokens, raw SQL, rows, or secrets.',
            suggestion: 'Remove the forbidden key and send only approved allowlisted metadata.',
        );
    }

    public static function nonAllowlistedKey(string $key): self
    {
        return new self(
            message: sprintf('Alert context key "%s" is not in the alert allowlist.', $key),
            context: 'Only minimized operational metadata keys may be included in outbound alerts.',
            suggestion: 'Use an approved key (e.g., resource_id, generation, status, reason_code, severity).',
        );
    }

    public static function invalidValueType(string $key, string $actualType): self
    {
        return new self(
            message: sprintf('Alert context key "%s" has unsupported value type "%s".', $key, $actualType),
            context: 'Outbound alert metadata only accepts scalar string, int, bool, or null values.',
            suggestion: 'Convert the metadata field to a safe scalar value before sending the alert.',
        );
    }

    public static function headerInjection(string $field): self
    {
        return new self(
            message: sprintf('Alert field "%s" must not contain newline characters.', $field),
            context: 'Control characters CR/LF in email header fields are rejected to prevent header injection.',
            suggestion: 'Strip CR/LF characters from recipient, severity, and subject before sending.',
        );
    }
}
