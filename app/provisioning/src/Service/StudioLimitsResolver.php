<?php

declare(strict_types=1);

namespace App\Provisioning\Service;

use App\Provisioning\Contract\StudioLimitsResolverInterface;
use App\Provisioning\ValueObject\StudioLimits;
use Marko\Database\Query\QueryBuilderFactoryInterface;

class StudioLimitsResolver implements StudioLimitsResolverInterface
{
    /**
     * @param array{statement_timeout_ms: int, max_rows: int, replication_insights: bool} $freeLimits
     * @param array{statement_timeout_ms: int, max_rows: int, replication_insights: bool} $founding50Limits
     * @param array{statement_timeout_ms: int, max_rows: int, replication_insights: bool} $proLimits
     */
    public function __construct(
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly array $freeLimits = [
            'statement_timeout_ms' => 5000,
            'max_rows' => 100,
            'replication_insights' => false,
        ],
        private readonly array $founding50Limits = [
            'statement_timeout_ms' => 15000,
            'max_rows' => 1000,
            'replication_insights' => true,
        ],
        private readonly array $proLimits = [
            'statement_timeout_ms' => 15000,
            'max_rows' => 1000,
            'replication_insights' => true,
        ],
    ) {}

    public function resolveForTenant(string $tenantId, bool $hasActiveProSubscription = false): StudioLimits
    {
        if ($hasActiveProSubscription) {
            return new StudioLimits(
                plan: 'pro',
                statementTimeoutMs: $this->proLimits['statement_timeout_ms'],
                maxRows: $this->proLimits['max_rows'],
                replicationInsights: $this->proLimits['replication_insights'],
            );
        }

        $allocation = $this->queryBuilder->create()
            ->table('founding50_allocations')
            ->select('status')
            ->where('tenant_id', '=', $tenantId)
            ->where('status', '=', 'active')
            ->first();

        if ($allocation !== null) {
            return new StudioLimits(
                plan: 'founding_50',
                statementTimeoutMs: $this->founding50Limits['statement_timeout_ms'],
                maxRows: $this->founding50Limits['max_rows'],
                replicationInsights: $this->founding50Limits['replication_insights'],
            );
        }

        return new StudioLimits(
            plan: 'free',
            statementTimeoutMs: $this->freeLimits['statement_timeout_ms'],
            maxRows: $this->freeLimits['max_rows'],
            replicationInsights: $this->freeLimits['replication_insights'],
        );
    }
}
