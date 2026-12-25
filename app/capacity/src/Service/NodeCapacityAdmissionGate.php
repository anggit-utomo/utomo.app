<?php

declare(strict_types=1);

namespace App\Capacity\Service;

use App\Capacity\Contract\AdmissionGateInterface;
use App\Capacity\Exception\AdmissionDeniedException;
use Marko\Database\Query\QueryBuilderFactoryInterface;

class NodeCapacityAdmissionGate implements AdmissionGateInterface
{
    public function __construct(
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly bool $admissionPaused,
        private readonly int $usableRamMb,
        private readonly int $baseOsRamMb,
        private readonly int $workerRamMb,
        private readonly int $mgmtRamMb,
        private readonly int $headroomReserveMb,
        private readonly int $perDbRamMb,
        private readonly string $defaultNodeId = 'node-1',
    ) {}

    public function assertAdmissible(?string $nodeId = null, ?int $additionalRamMb = null): void
    {
        $resolvedNodeId = $nodeId ?? $this->defaultNodeId;
        $snapshot = $this->snapshot($resolvedNodeId, $additionalRamMb);
        if ($snapshot['admissible']) {
            return;
        }

        if ($snapshot['admission_paused']) {
            throw AdmissionDeniedException::paused($resolvedNodeId);
        }

        if ($snapshot['reason'] === 'headroom_unknown') {
            throw AdmissionDeniedException::headroomUnknown($resolvedNodeId);
        }

        throw AdmissionDeniedException::headroomExhausted(
            $resolvedNodeId,
            $snapshot['projected_ram_mb'],
            $snapshot['usable_ram_mb'],
        );
    }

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
    public function snapshot(?string $nodeId = null, ?int $additionalRamMb = null): array
    {
        $resolvedNodeId = $nodeId ?? $this->defaultNodeId;
        $activeDatabases = (int) $this->queryBuilder->create()
            ->table('database_resources')
            ->where('status', '!=', 'deleted')
            ->count();

        $deltaMb = $additionalRamMb ?? $this->perDbRamMb;
        $projectedMb = ($activeDatabases * $this->perDbRamMb)
            + $deltaMb
            + $this->baseOsRamMb
            + $this->workerRamMb
            + $this->mgmtRamMb
            + $this->headroomReserveMb;

        if ($this->admissionPaused) {
            return [
                'node_id' => $resolvedNodeId,
                'admissible' => false,
                'admission_paused' => true,
                'active_databases' => $activeDatabases,
                'projected_ram_mb' => $projectedMb,
                'usable_ram_mb' => $this->usableRamMb,
                'reason' => 'admission_paused',
            ];
        }

        if ($this->usableRamMb <= 0 || $this->perDbRamMb <= 0 || $deltaMb < 0) {
            return [
                'node_id' => $resolvedNodeId,
                'admissible' => false,
                'admission_paused' => false,
                'active_databases' => $activeDatabases,
                'projected_ram_mb' => $projectedMb,
                'usable_ram_mb' => $this->usableRamMb,
                'reason' => 'headroom_unknown',
            ];
        }

        if ($projectedMb > $this->usableRamMb) {
            return [
                'node_id' => $resolvedNodeId,
                'admissible' => false,
                'admission_paused' => false,
                'active_databases' => $activeDatabases,
                'projected_ram_mb' => $projectedMb,
                'usable_ram_mb' => $this->usableRamMb,
                'reason' => 'headroom_exhausted',
            ];
        }

        return [
            'node_id' => $resolvedNodeId,
            'admissible' => true,
            'admission_paused' => false,
            'active_databases' => $activeDatabases,
            'projected_ram_mb' => $projectedMb,
            'usable_ram_mb' => $this->usableRamMb,
            'reason' => null,
        ];
    }
}
