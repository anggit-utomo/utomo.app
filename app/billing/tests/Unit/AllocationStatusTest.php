<?php

declare(strict_types=1);

use App\Billing\Enum\AllocationStatus;

it('exposes the expected Founding 50 allocation lifecycle statuses', function (): void {
    expect(AllocationStatus::Reserved->value)->toBe('reserved');
    expect(AllocationStatus::Active->value)->toBe('active');
    expect(AllocationStatus::ExpiredGrace->value)->toBe('expired_grace');
});
