<?php

declare(strict_types=1);

use App\Provisioning\Enum\DatabaseResourceStatus;
use App\Provisioning\Enum\EvidenceType;
use App\Provisioning\Enum\OperationIntentStatus;

it('exposes the expected provisioning lifecycle enums', function (): void {
    expect(DatabaseResourceStatus::Provisioning->value)->toBe('provisioning');
    expect(DatabaseResourceStatus::Ready->value)->toBe('ready');
    expect(DatabaseResourceStatus::Unknown->value)->toBe('unknown');

    expect(OperationIntentStatus::Accepted->value)->toBe('accepted');
    expect(OperationIntentStatus::InProgress->value)->toBe('in_progress');
    expect(OperationIntentStatus::Succeeded->value)->toBe('succeeded');
    expect(OperationIntentStatus::OutcomeUnknown->value)->toBe('outcome_unknown');

    expect(EvidenceType::ProvisionVerified->value)->toBe('provision_verified');
    expect(EvidenceType::ExternalActivation->value)->toBe('external_activation');
    expect(EvidenceType::RevocationVerified->value)->toBe('revocation_verified');
});
