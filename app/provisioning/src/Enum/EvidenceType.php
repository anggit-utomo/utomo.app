<?php

declare(strict_types=1);

namespace App\Provisioning\Enum;

enum EvidenceType: string
{
    case ProvisionVerified = 'provision_verified';
    case ExternalActivation = 'external_activation';
    case RevocationVerified = 'revocation_verified';
}
