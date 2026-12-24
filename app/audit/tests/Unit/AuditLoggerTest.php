<?php

declare(strict_types=1);

use App\Audit\Exception\ForbiddenAuditMetadataException;
use App\Audit\Service\AuditLogger;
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
            throw new RuntimeException('Not implemented in stub.');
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

it('rejects forbidden audit metadata keys', function (string $forbiddenKey): void {
    $logger = new AuditLogger(fakeConnection());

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
    $logger = new AuditLogger(fakeConnection());

    expect(fn () => $logger->assertAllowlistedMetadata(['arbitrary_blob' => 'x']))
        ->toThrow(ForbiddenAuditMetadataException::class);
});

it('accepts allowlisted scalar metadata keys', function (): void {
    $logger = new AuditLogger(fakeConnection());

    $clean = $logger->assertAllowlistedMetadata([
        'reason_code' => 'ok',
        'slot_number' => 1,
        'verified' => true,
        'kind' => 'personal',
    ]);

    expect($clean)->toBe([
        'reason_code' => 'ok',
        'slot_number' => 1,
        'verified' => true,
        'kind' => 'personal',
    ]);
});
