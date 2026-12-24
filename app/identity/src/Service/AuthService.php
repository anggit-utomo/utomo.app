<?php

declare(strict_types=1);

namespace App\Identity\Service;

use App\Identity\Contract\AuthServiceInterface;
use App\Identity\Exception\AuthenticationException;
use DateTimeImmutable;
use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Connection\TransactionInterface;
use Throwable;

class AuthService implements AuthServiceInterface
{
    private const int MIN_PASSWORD_LENGTH = 12;
    private const int MAX_PASSWORD_LENGTH = 128;

    private static ?string $dummyHash = null;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly TransactionInterface $transactions,
    ) {}

    public function register(string $principalId, string $email, string $plainPassword): string
    {
        $passwordLength = mb_strlen($plainPassword);
        if ($passwordLength < self::MIN_PASSWORD_LENGTH) {
            throw AuthenticationException::weakPassword();
        }
        if ($passwordLength > self::MAX_PASSWORD_LENGTH) {
            throw AuthenticationException::passwordTooLong();
        }

        $normalizedEmail = $this->normalizeEmail($email);
        if (filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw AuthenticationException::invalidEmail();
        }

        $hash = password_hash($plainPassword, PASSWORD_ARGON2ID);

        try {
            $this->transactions->transaction(function () use ($principalId, $normalizedEmail, $hash): void {
                $this->connection->execute(
                    'INSERT INTO "principals" ("id", "email", "password_hash") VALUES (:id, :email, :password_hash)',
                    [
                        'id' => $principalId,
                        'email' => $normalizedEmail,
                        'password_hash' => $hash,
                    ],
                );
            });
        } catch (Throwable $exception) {
            if ($this->isDuplicateEmailViolation($exception)) {
                throw AuthenticationException::duplicateEmail();
            }

            throw $exception;
        }

        return $principalId;
    }

    public function verifyCredentials(string $email, string $plainPassword): string
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $rows = $this->connection->query(
            'SELECT "id", "password_hash" FROM "principals" WHERE LOWER("email") = :email LIMIT 1',
            ['email' => $normalizedEmail],
        );

        if ($rows === []) {
            password_verify($plainPassword, self::dummyPasswordHash());
            throw AuthenticationException::invalidCredentials();
        }

        $row = $rows[0];
        $hash = (string) ($row['password_hash'] ?? '');
        if (!password_verify($plainPassword, $hash)) {
            throw AuthenticationException::invalidCredentials();
        }

        return (string) $row['id'];
    }

    public function markEmailVerified(string $principalId, DateTimeImmutable $verifiedAt): void
    {
        $affected = $this->connection->execute(
            'UPDATE "principals" SET "email_verified_at" = :verified_at WHERE "id" = :id',
            [
                'id' => $principalId,
                'verified_at' => $verifiedAt->format(DATE_ATOM),
            ],
        );

        if ($affected === 0) {
            throw AuthenticationException::principalNotFound($principalId);
        }
    }

    public function issueSession(string $principalId, int $ttlSeconds = 86400): string
    {
        if ($ttlSeconds <= 0) {
            throw AuthenticationException::invalidSessionTtl();
        }

        $sessionId = bin2hex(random_bytes(32));
        $now = time();

        $this->transactions->transaction(function () use ($sessionId, $principalId, $now, $ttlSeconds): void {
            $this->connection->execute(
                'INSERT INTO "sessions" ("id", "payload", "last_activity") VALUES (:id, :payload, :last_activity)',
                [
                    'id' => $sessionId,
                    'payload' => json_encode(['principal_id' => $principalId], JSON_THROW_ON_ERROR),
                    'last_activity' => $now,
                ],
            );

            $this->connection->execute(
                'INSERT INTO "principal_sessions" ("session_id", "principal_id", "expires_at") '
                . 'VALUES (:session_id, :principal_id, CURRENT_TIMESTAMP + make_interval(secs => :ttl_seconds))',
                [
                    'session_id' => $sessionId,
                    'principal_id' => $principalId,
                    'ttl_seconds' => $ttlSeconds,
                ],
            );
        });

        return $sessionId;
    }

    public function resolveActiveSession(string $sessionId): ?string
    {
        $rows = $this->connection->query(
            'SELECT ps."principal_id" FROM "principal_sessions" ps '
            . 'INNER JOIN "sessions" s ON s."id" = ps."session_id" '
            . 'WHERE ps."session_id" = :session_id AND ps."revoked_at" IS NULL AND ps."expires_at" > CURRENT_TIMESTAMP LIMIT 1',
            ['session_id' => $sessionId],
        );

        if ($rows === []) {
            return null;
        }

        $this->connection->execute(
            'UPDATE "sessions" SET "last_activity" = :last_activity WHERE "id" = :session_id',
            [
                'last_activity' => time(),
                'session_id' => $sessionId,
            ],
        );

        return (string) $rows[0]['principal_id'];
    }

    public function revokeSession(string $sessionId): void
    {
        $this->connection->execute(
            'UPDATE "principal_sessions" SET "revoked_at" = CURRENT_TIMESTAMP WHERE "session_id" = :session_id AND "revoked_at" IS NULL',
            ['session_id' => $sessionId],
        );
    }

    private function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    private function isDuplicateEmailViolation(Throwable $exception): bool
    {
        $current = $exception;
        while ($current !== null) {
            $isUnique = (string) $current->getCode() === '23505' || str_contains($current->getMessage(), '23505');
            if ($isUnique && str_contains(strtolower($current->getMessage()), 'email')) {
                return true;
            }
            $current = $current->getPrevious();
        }

        return false;
    }

    private static function dummyPasswordHash(): string
    {
        return self::$dummyHash ??= password_hash('dummy-timing-guard-password', PASSWORD_ARGON2ID);
    }
}
