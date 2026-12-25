<?php

declare(strict_types=1);

namespace App\Provisioning\ValueObject;

readonly class StudioLimits
{
    public function __construct(
        public string $plan,
        public int $statementTimeoutMs,
        public int $maxRows,
        public bool $replicationInsights,
    ) {}

    /**
     * @return array{plan: string, statement_timeout_ms: int, max_rows: int, replication_insights: bool}
     */
    public function toArray(): array
    {
        return [
            'plan' => $this->plan,
            'statement_timeout_ms' => $this->statementTimeoutMs,
            'max_rows' => $this->maxRows,
            'replication_insights' => $this->replicationInsights,
        ];
    }
}
