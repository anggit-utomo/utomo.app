<?php

declare(strict_types=1);

namespace App\Provisioning\Contract;

interface ActivationObserverInterface
{
    public function observeConnectionEvent(
        string $dbName,
        string $roleName,
        string $applicationName,
        string $source,
    ): bool;

    public function parseAndObserveLogLine(string $logLine): bool;

    /**
     * @param list<array{datname?: string|null, usename?: string|null, application_name?: string|null}> $sessions
     */
    public function pollActiveSessions(array $sessions): int;
}
