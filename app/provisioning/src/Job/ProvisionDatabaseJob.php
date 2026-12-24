<?php

declare(strict_types=1);

namespace App\Provisioning\Job;

use App\Provisioning\Contract\ProvisioningCoordinatorInterface;
use Marko\Queue\Job;

class ProvisionDatabaseJob extends Job
{
    // Provisioning must never blind-retry on ambiguous failures; coordinator sets outcome_unknown.
    public protected(set) ?int $maxAttempts = 1;

    public function __construct(
        public readonly string $intentId,
    ) {}

    public function handle(ProvisioningCoordinatorInterface $coordinator): void
    {
        $coordinator->executeProvisionIntent($this->intentId);
    }
}
