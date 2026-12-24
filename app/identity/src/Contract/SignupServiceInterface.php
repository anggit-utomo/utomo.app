<?php

declare(strict_types=1);

namespace App\Identity\Contract;

interface SignupServiceInterface
{
    /**
     * @return array{principal_id: string, tenant_id: string, project_id: string, session_id: string}
     */
    public function signup(string $email, string $plainPassword, string $tenantName): array;
}
