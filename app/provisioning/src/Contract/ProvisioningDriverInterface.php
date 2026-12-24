<?php

declare(strict_types=1);

namespace App\Provisioning\Contract;

interface ProvisioningDriverInterface
{
    public function provision(string $dbName, string $roleName, string $password): void;

    public function verifyConnectivity(string $dbName, string $roleName, string $password): bool;

    public function rotatePassword(string $roleName, string $newPassword): void;

    public function terminateActiveSessions(string $dbName, string $roleName): int;

    public function countActiveSessions(string $dbName, string $roleName): int;

    public function setLoginEnabled(string $roleName, bool $enabled): void;

    /**
     * @return array{database_exists: bool, role_exists: bool}
     */
    public function resourceExistsInCatalog(string $dbName, string $roleName): array;

    public function deprovision(string $dbName, string $roleName): void;
}
