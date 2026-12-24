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
}
