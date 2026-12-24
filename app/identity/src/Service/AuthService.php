<?php

declare(strict_types=1);

namespace App\Identity\Service;

use App\Identity\Exception\AuthenticationException;
use DateTimeImmutable;
use Marko\Database\Connection\ConnectionInterface;

class AuthService
{
    private const int MIN_PASSWORD_LENGTH = 12;

    public function __construct(
        private readonly ConnectionInterface $connection,
    ) {}

    public function register(string $principalId, string $email, string $plainPassword): string
    {
        if (strlen($plainPassword) < self::MIN_PASSWORD_LENGTH) {
            throw AuthenticationException::weakPassword();
        }

        $normalizedEmail = strtolower(trim($email));
        $existing = $this->connection->query(
            'SELECT 1 FROM "principals" WHERE LOWER("email") = :email LIMIT 1',
            ['email' => $normalizedEmail],
        );

        if ($existing !== []) {
            throw AuthenticationException::duplicateEmail();
        }

        $hash = password_hash($plainPassword, PASSWORD_ARGON2ID);
        $this->connection->execute(
            'INSERT INTO "principals" ("id", "email", "password_hash") VALUES (:id, :email, :password_hash)',
            [
                'id' => $principalId,
                'email' => $normalizedEmail,
                'password_hash' => $hash,
            ],
        );

        return $principalId;
    }

    public function verifyCredentials(string $email, string $plainPassword): string
    {
        $normalizedEmail = strtolower(trim($email));
        $rows = $this->connection->query(
            'SELECT "id", "password_hash" FROM "principals" WHERE LOWER("email") = :email LIMIT 1',
            ['email' => $normalizedEmail],
        );

        if ($rows === []) {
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
        $this->connection->execute(
            'UPDATE "principals" SET "email_verified_at" = :verified_at WHERE "id" = :id',
            [
                'id' => $principalId,
                'verified_at' => $verifiedAt->format(DATE_ATOM),
            ],
        );
    }

    public function issueSession(string $principalId, int $ttlSeconds = 86400): string
    {
        $sessionId = bin2hex(random_bytes(32));
        $now = time();
        $expiresAt = (new DateTimeImmutable())->setTimestamp($now + $ttlSeconds);

        $this->connection->execute(
            'INSERT INTO "sessions" ("id", "payload", "last_activity") VALUES (:id, :payload, :last_activity)',
            [
                'id' => $sessionId,
                'payload' => json_encode(['principal_id' => $principalId], JSON_THROW_ON_ERROR),
                'last_activity' => $now,
            ],
        );

        $this->connection->execute(
            'INSERT INTO "principal_sessions" ("session_id", "principal_id", "expires_at") VALUES (:session_id, :principal_id, :expires_at)',
            [
                'session_id' => $sessionId,
                'principal_id' => $principalId,
                'expires_at' => $expiresAt->format(DATE_ATOM),
            ],
        );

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

        return (string) $rows[0]['principal_id'];
    }

    public function revokeSession(string $sessionId): void
    {
        $this->connection->execute(
            'UPDATE "principal_sessions" SET "revoked_at" = CURRENT_TIMESTAMP WHERE "session_id" = :session_id',
            ['session_id' => $sessionId],
        );
        $this->connection->execute(
            'DELETE FROM "sessions" WHERE "id" = :session_id',
            ['session_id' => $sessionId],
        );
    }
}
