<?php

declare(strict_types=1);

namespace App\Provisioning\Contract;

interface ProvisioningDriverInterface
{
    public function provision(string $dbName, string $roleName, string $password): void;

    public function verifyConnectivity(string $dbName, string $roleName, string $password): bool;

    public function deprovision(string $dbName, string $roleName): void;
}
