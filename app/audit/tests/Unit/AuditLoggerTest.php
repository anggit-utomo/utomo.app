<?php

declare(strict_types=1);

use App\Audit\Contract\MembershipCheckerInterface;
use App\Audit\Exception\ForbiddenAuditMetadataException;
use App\Audit\Service\AuditLogger;
use Marko\Core\Exceptions\UnsupportedFeatureException;
use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Connection\StatementInterface;

function fakeConnection(): ConnectionInterface
{
    return new class implements ConnectionInterface {
        public function connect(): void {}

        public function disconnect(): void {}

        public function isConnected(): bool
        {
            return false;
        }

        public function query(string $sql, array $bindings = []): array
        {
            return [];
        }

        public function execute(string $sql, array $bindings = []): int
        {
            return 1;
        }

        public function prepare(string $sql): StatementInterface
        {
            throw UnsupportedFeatureException::forDriver(
                feature: 'prepare',
                driver: 'stub',
                suggestion: 'Use query() or execute() in unit test stubs.',
            );
        }

        public function lastInsertId(): int
        {
            return 0;
        }

        public function driverName(): string
        {
            return 'pgsql';
        }

        public function supportsReturning(): bool
        {
            return true;
        }

        public function quoteIdentifier(string $identifier): string
        {
            return '"' . $identifier . '"';
        }
    };
}

function noopMembershipChecker(): MembershipCheckerInterface
{
    return new class implements MembershipCheckerInterface {
        public function assertMembership(string $principalId, string $tenantId): void {}
    };
}

it('rejects forbidden audit metadata keys', function (string $forbiddenKey): void {
    $logger = new AuditLogger(fakeConnection(), noopMembershipChecker());

    expect(fn () => $logger->assertAllowlistedMetadata([$forbiddenKey => 'sensitive']))
        ->toThrow(ForbiddenAuditMetadataException::class);
})->with([
    'password',
    'db_password',
    'sql',
    'raw_sql',
    'token',
    'access_token',
    'secret',
    'rows',
    'query',
    'credential',
]);

it('rejects non-allowlisted keys', function (): void {
    $logger = new AuditLogger(fakeConnection(), noopMembershipChecker());

    expect(fn () => $logger->assertAllowlistedMetadata(['arbitrary_blob' => 'x']))
        ->toThrow(ForbiddenAuditMetadataException::class);
});

it('rejects float values, oversized strings, and duplicate keys after lowercase normalization', function (): void {
    $logger = new AuditLogger(fakeConnection(), noopMembershipChecker());

    expect(fn () => $logger->assertAllowlistedMetadata(['count' => 1.5]))
        ->toThrow(ForbiddenAuditMetadataException::class);

    expect(fn () => $logger->assertAllowlistedMetadata(['reason_code' => str_repeat('x', 257)]))
        ->toThrow(ForbiddenAuditMetadataException::class);

    expect(fn () => $logger->assertAllowlistedMetadata(['Kind' => 'personal', 'kind' => 'team']))
        ->toThrow(ForbiddenAuditMetadataException::class);
});

it('accepts allowlisted scalar metadata keys and normalizes keys to lowercase', function (): void {
    $logger = new AuditLogger(fakeConnection(), noopMembershipChecker());

    $clean = $logger->assertAllowlistedMetadata([
        'reason_code' => 'ok',
        'slot_number' => 1,
        'verified' => true,
        'Kind' => 'personal',
    ]);

    expect($clean)->toBe([
        'reason_code' => 'ok',
        'slot_number' => 1,
        'verified' => true,
        'kind' => 'personal',
    ]);
});
