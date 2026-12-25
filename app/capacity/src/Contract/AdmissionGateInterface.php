<?php

declare(strict_types=1);

namespace App\Capacity\Contract;

interface AdmissionGateInterface
{
    /**
     * Assert that the node can safely admit one more database provisioning request.
     * Fails closed when admission_paused is true, headroom is unknown, or P + B + W + M + H > U.
     */
    public function assertAdmissible(string $nodeId = 'node-1', ?int $additionalRamMb = null): void;

    /**
     * @return array{
     *     node_id: string,
     *     admissible: bool,
     *     admission_paused: bool,
     *     active_databases: int,
     *     projected_ram_mb: int,
     *     usable_ram_mb: int,
     *     reason: ?string
     * }
     */
    public function snapshot(string $nodeId = 'node-1', ?int $additionalRamMb = null): array;
}
