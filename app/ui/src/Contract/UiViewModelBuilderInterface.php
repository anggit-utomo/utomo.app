<?php

declare(strict_types=1);

namespace App\Ui\Contract;

interface UiViewModelBuilderInterface
{
    /**
     * @return array{
     *     providers: list<array{id: string, label: string, enabled: bool, badge: string|null}>
     * }
     */
    public function authProps(): array;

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
    ): array;

    /**
     * Wraps a newly generated password for one-time display only.
     *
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
    ): array;
}
