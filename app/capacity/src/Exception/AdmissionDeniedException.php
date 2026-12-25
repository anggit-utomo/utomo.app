<?php

declare(strict_types=1);

namespace App\Capacity\Exception;

use Marko\Core\Exceptions\MarkoException;

class AdmissionDeniedException extends MarkoException
{
    public static function paused(string $nodeId): self
    {
        return new self(
            message: 'Provisioning is temporarily paused by the operator admission gate.',
            context: sprintf('Node "%s" has admission_paused enabled (DL-912).', $nodeId),
            suggestion: 'Wait until the operator resumes admission after verifying node headroom and isolation.',
        );
    }

    public static function headroomUnknown(string $nodeId): self
    {
        return new self(
            message: 'Provisioning is denied because node headroom is unknown.',
            context: sprintf('Node "%s" has invalid or unconfigured capacity bounds.', $nodeId),
            suggestion: 'Configure positive capacity bounds in config/capacity.php before admitting new databases.',
        );
    }

    public static function headroomExhausted(string $nodeId, int $projectedRamMb, int $usableRamMb): self
    {
        return new self(
            message: 'Provisioning is denied because node capacity headroom is exhausted.',
            context: sprintf(
                'Node "%s" projected usage (%d MB) exceeds usable budget (%d MB) under P + B + W + M + H <= U.',
                $nodeId,
                $projectedRamMb,
                $usableRamMb,
            ),
            suggestion: 'Free capacity on this node or route provisioning to a node with sufficient headroom.',
        );
    }
}
