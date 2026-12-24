<?php

declare(strict_types=1);

namespace App\Billing\Contract;

use DateTimeImmutable;

interface Founding50AllocatorInterface
{
    /**
     * @return array{
     *     id: string,
     *     principal_id: string,
     *     tenant_id: string,
     *     slot_number: int,
     *     status: string,
     *     benefit_started_at: ?string,
     *     benefit_expires_at: ?string,
     *     consented_at: string
     * }
     */
    public function claim(
        string $allocationId,
        string $principalId,
        string $tenantId,
        DateTimeImmutable $consentedAt,
    ): array;

    /**
     * @return array{
     *     id: string,
     *     principal_id: string,
     *     tenant_id: string,
     *     slot_number: int,
     *     status: string,
     *     benefit_started_at: string,
     *     benefit_expires_at: string,
     *     consented_at: string
     * }
     */
    public function startBenefitOnFirstVerifiedDatabase(
        string $principalId,
        string $tenantId,
        string $databaseResourceId,
        int $generation,
    ): array;

    public function expireDueBenefits(): int;

    /**
     * @return array<string, mixed>|null
     */
    public function findForPrincipal(string $principalId): ?array;
}
