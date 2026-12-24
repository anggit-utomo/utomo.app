<?php

declare(strict_types=1);

namespace App\Identity\Service;

use App\Identity\Contract\AuthServiceInterface;
use App\Identity\Contract\EmailVerificationServiceInterface;
use App\Identity\Exception\AuthenticationException;
use DateTimeImmutable;
use Marko\Database\Connection\TransactionInterface;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Database\Query\Sql;
use Marko\Mail\Contracts\MailerInterface;
use Marko\Mail\Message;

class EmailVerificationService implements EmailVerificationServiceInterface
{
    public function __construct(
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly TransactionInterface $transactions,
        private readonly AuthServiceInterface $auth,
        private readonly MailerInterface $mailer,
    ) {}

    public function sendVerificationEmail(
        string $principalId,
        string $email,
        string $baseUrl,
        int $ttlSeconds = 86400,
    ): string {
        if ($ttlSeconds <= 0) {
            throw AuthenticationException::invalidSessionTtl();
        }

        $plainToken = bin2hex(random_bytes(32));
        $tokenDigest = hash('sha256', $plainToken);
        $expiresAt = new DateTimeImmutable(sprintf('+%d seconds', $ttlSeconds));
        $verifyUrl = rtrim($baseUrl, '/') . '/verify-email?token=' . urlencode($plainToken);

        $this->transactions->transaction(function () use ($principalId, $tokenDigest, $expiresAt): void {
            $this->queryBuilder->create()
                ->table('email_verification_tokens')
                ->insert([
                    'id' => self::uuidV4(),
                    'principal_id' => $principalId,
                    'token_digest' => $tokenDigest,
                    'expires_at' => $expiresAt,
                    'used_at' => null,
                ]);
        });

        $message = Message::create()
            ->to($email)
            ->subject('Verify your utomo.app email address')
            ->text(sprintf(
                "Welcome to utomo.app.\n\nVerify your email address using the single-use link below:\n%s\n\nThis link expires in %d hours.",
                $verifyUrl,
                max(1, intdiv($ttlSeconds, 3600)),
            ));

        $this->mailer->send($message);

        return $verifyUrl;
    }

    public function verifyToken(string $plainToken): string
    {
        $trimmed = trim($plainToken);
        if ($trimmed === '') {
            throw AuthenticationException::invalidVerificationToken();
        }

        $tokenDigest = hash('sha256', $trimmed);

        /** @var string $principalId */
        $principalId = $this->transactions->transaction(function () use ($tokenDigest): string {
            $row = $this->queryBuilder->create()
                ->table('email_verification_tokens')
                ->select('id', 'principal_id', 'expires_at', 'used_at')
                ->where('token_digest', '=', $tokenDigest)
                ->lockForUpdate()
                ->first();

            if ($row === null || $row['used_at'] !== null) {
                throw AuthenticationException::invalidVerificationToken();
            }

            $expiresAt = new DateTimeImmutable((string) $row['expires_at']);
            if ($expiresAt <= new DateTimeImmutable()) {
                throw AuthenticationException::expiredVerificationToken();
            }

            $updated = $this->queryBuilder->create()
                ->table('email_verification_tokens')
                ->where('id', '=', (string) $row['id'])
                ->whereNull('used_at')
                ->update([
                    'used_at' => Sql::expr('CURRENT_TIMESTAMP'),
                ]);

            if ($updated === 0) {
                throw AuthenticationException::invalidVerificationToken();
            }

            $principalId = (string) $row['principal_id'];
            $this->auth->markEmailVerified($principalId, new DateTimeImmutable());

            return $principalId;
        });

        return $principalId;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
