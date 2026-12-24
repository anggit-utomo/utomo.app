<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Identity\Exception\AuthenticationException;
use App\Identity\Service\AuthService;
use App\Identity\Service\EmailVerificationService;
use App\Identity\Service\SignupService;
use App\Tenancy\Service\TenantService;
use Marko\Core\Application;
use Marko\Mail\Contracts\MailerInterface;

it('sends a single-use SHA-256 verification link via Mailpit SMTP, verifies once, and rejects reuse or expiry', function (): void {
    // Clear Mailpit inbox before testing
    $ctx = stream_context_create(['http' => ['method' => 'DELETE', 'timeout' => 5]]);
    @file_get_contents('http://127.0.0.1:8025/api/v1/messages', false, $ctx);

    $app = Application::boot(dirname(__DIR__, 2));
    restore_error_handler();
    restore_exception_handler();

    /** @var MailerInterface $mailer */
    $mailer = $app->container->get(MailerInterface::class);

    runInRollback(function (PDO $pdo) use ($mailer): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $verification = new EmailVerificationService($qb, $conn, $auth, $mailer);

        $user = $signup->signup('verify@utomo.test', 'very-strong-pass-123', 'Verify Tenant');
        $verifyUrl = $verification->sendVerificationEmail(
            $user['principal_id'],
            'verify@utomo.test',
            'http://127.0.0.1:8000',
        );

        parse_str((string) parse_url($verifyUrl, PHP_URL_QUERY), $query);
        $plainToken = (string) ($query['token'] ?? '');
        expect($plainToken)->not->toBeEmpty();

        // Confirm database stores ONLY the SHA-256 digest, never the plaintext token
        $tokenRow = $qb->create()
            ->table('email_verification_tokens')
            ->select('id', 'token_digest', 'used_at')
            ->where('principal_id', '=', $user['principal_id'])
            ->first();
        expect($tokenRow)->not->toBeNull();
        expect((string) $tokenRow['token_digest'])->toBe(hash('sha256', $plainToken));
        expect((string) $tokenRow['token_digest'])->not->toBe($plainToken);

        // Confirm Mailpit received the email via SMTP
        $messagesJson = (string) file_get_contents('http://127.0.0.1:8025/api/v1/messages');
        $messages = (array) json_decode($messagesJson, true, 512, JSON_THROW_ON_ERROR);
        expect((int) ($messages['total'] ?? 0))->toBeGreaterThanOrEqual(1);

        // Verify once succeeds and sets email_verified_at + used_at
        $verifiedPrincipalId = $verification->verifyToken($plainToken);
        expect($verifiedPrincipalId)->toBe($user['principal_id']);

        $principalRow = $qb->create()->table('principals')->select('email_verified_at')->where('id', '=', $user['principal_id'])->first();
        expect($principalRow['email_verified_at'])->not->toBeNull();

        $usedRow = $qb->create()->table('email_verification_tokens')->select('used_at')->where('id', '=', (string) $tokenRow['id'])->first();
        expect($usedRow['used_at'])->not->toBeNull();

        // Reuse fails cleanly
        expect(fn () => $verification->verifyToken($plainToken))
            ->toThrow(AuthenticationException::class, 'invalid or has already been used');

        // Expired token fails cleanly
        $expiredPlain = bin2hex(random_bytes(32));
        $qb->create()->table('email_verification_tokens')->insert([
            'id' => '00000000-0000-4000-8000-000000000077',
            'principal_id' => $user['principal_id'],
            'token_digest' => hash('sha256', $expiredPlain),
            'expires_at' => new DateTimeImmutable('-1 hour'),
            'used_at' => null,
        ]);
        expect(fn () => $verification->verifyToken($expiredPlain))
            ->toThrow(AuthenticationException::class, 'expired');
    });
});
