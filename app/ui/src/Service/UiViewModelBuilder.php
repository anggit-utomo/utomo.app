<?php

declare(strict_types=1);

namespace App\Ui\Service;

use App\Ui\Contract\UiViewModelBuilderInterface;
use App\Ui\Enum\TruthfulStatusBadge;

class UiViewModelBuilder implements UiViewModelBuilderInterface
{
    /** @var list<string> */
    private const array SENSITIVE_KEYS = [
        'password',
        'password_hash',
        'one_time_password',
        'secret',
        'token',
        'credential',
    ];

    /**
     * @return array{
     *     providers: list<array{id: string, label: string, enabled: bool, badge: string|null}>
     * }
     */
    public function authProps(): array
    {
        return [
            'providers' => [
                ['id' => 'email', 'label' => 'Continue with Email', 'enabled' => true, 'badge' => null],
                ['id' => 'github', 'label' => 'Continue with GitHub', 'enabled' => false, 'badge' => 'Coming Soon'],
                ['id' => 'google', 'label' => 'Continue with Google', 'enabled' => false, 'badge' => 'Coming Soon'],
            ],
        ];
    }

    /**
     * @param array<string, mixed>|null $founding50
     * @param list<array<string, mixed>> $databases
     * @param list<array<string, mixed>> $auditEvents
     * @return array{
     *     founding50: array<string, mixed>|null,
     *     databases: list<array<string, mixed>>,
     *     auditEvents: list<array<string, mixed>>
     * }
     */
    public function dashboardProps(
        ?array $founding50,
        array $databases,
        array $auditEvents,
    ): array {
        $safeDatabases = [];
        foreach ($databases as $database) {
            $cleaned = $this->stripSensitiveKeys($database);
            $rawStatus = (string) ($cleaned['status'] ?? 'pending');
            $cleaned['badge'] = TruthfulStatusBadge::fromDomainStatus($rawStatus)->meta();
            $cleaned['activated'] = ($cleaned['activated_at'] ?? null) !== null;
            $safeDatabases[] = $cleaned;
        }

        $safeAudit = [];
        foreach ($auditEvents as $event) {
            $safeAudit[] = $this->stripSensitiveKeys($event);
        }

        $safeFounding = null;
        if ($founding50 !== null) {
            $safeFounding = $this->stripSensitiveKeys($founding50);
            $safeFounding['badge'] = TruthfulStatusBadge::fromDomainStatus((string) ($safeFounding['status'] ?? 'pending'))->meta();
        }

        return [
            'founding50' => $safeFounding,
            'databases' => $safeDatabases,
            'auditEvents' => $safeAudit,
        ];
    }

    /**
     * @return array{
     *     revealOnce: true,
     *     databaseResourceId: string,
     *     version: int,
     *     oneTimePassword: string,
     *     notice: string
     * }
     */
    public function oneTimeCredentialPayload(
        string $databaseResourceId,
        int $version,
        string $oneTimePassword,
    ): array {
        return [
            'revealOnce' => true,
            'databaseResourceId' => $databaseResourceId,
            'version' => $version,
            'oneTimePassword' => $oneTimePassword,
            'notice' => 'Copy this password now. It is shown once and is never stored or displayed again after you dismiss this dialog.',
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function stripSensitiveKeys(array $row): array
    {
        $clean = [];
        foreach ($row as $key => $value) {
            $lower = strtolower((string) $key);
            if (in_array($lower, self::SENSITIVE_KEYS, true)) {
                continue;
            }
            $clean[$key] = $value;
        }

        return $clean;
    }
}
