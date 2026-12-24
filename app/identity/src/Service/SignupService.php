<?php

declare(strict_types=1);

namespace App\Identity\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Identity\Contract\AuthServiceInterface;
use App\Identity\Contract\SignupServiceInterface;
use App\Tenancy\Contract\TenantServiceInterface;
use Marko\Database\Connection\TransactionInterface;

class SignupService implements SignupServiceInterface
{
    public function __construct(
        private readonly AuthServiceInterface $auth,
        private readonly TenantServiceInterface $tenancy,
        private readonly AuditLoggerInterface $audit,
        private readonly TransactionInterface $transactions,
    ) {}

    /**
     * @return array{principal_id: string, tenant_id: string, project_id: string, session_id: string}
     */
    public function signup(string $email, string $plainPassword, string $tenantName): array
    {
        /** @var array{principal_id: string, tenant_id: string, project_id: string, session_id: string} $result */
        $result = $this->transactions->transaction(function () use ($email, $plainPassword, $tenantName): array {
            $principalId = self::uuidV4();
            $tenantId = self::uuidV4();
            $projectId = self::uuidV4();

            $this->auth->register($principalId, $email, $plainPassword);
            $this->tenancy->createPersonalTenantWithDefaultProject($tenantId, $projectId, $principalId, $tenantName);
            $sessionId = $this->auth->issueSession($principalId);

            $this->audit->record(
                id: self::uuidV4(),
                tenantId: $tenantId,
                principalId: $principalId,
                action: 'principal.signup',
                targetType: 'principal',
                targetId: $principalId,
                targetGeneration: null,
                outcome: 'succeeded',
                metadata: ['kind' => 'personal', 'method' => 'password'],
            );

            return [
                'principal_id' => $principalId,
                'tenant_id' => $tenantId,
                'project_id' => $projectId,
                'session_id' => $sessionId,
            ];
        });

        return $result;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
