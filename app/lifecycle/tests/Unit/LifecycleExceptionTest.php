<?php

declare(strict_types=1);

use App\Lifecycle\Exception\LifecycleException;

it('builds clear domain exceptions for invalid transitions and reclamation failures', function (): void {
    $transition = LifecycleException::invalidTransition('db-1', 'deleted', 'ready');
    expect($transition->getMessage())->toContain('deleted');
    expect($transition->getMessage())->toContain('ready');

    $reclaim = LifecycleException::reclamationFailed('db-1', 'role still present');
    expect($reclaim->getContext())->toContain('role still present');
});
