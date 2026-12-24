<?php

declare(strict_types=1);

use App\Notifications\Enum\AlertDeliveryStatus;
use App\Notifications\Service\EmailAlertChannel;
use Marko\Core\Application;
use Marko\Mail\Contracts\MailerInterface;

it('delivers secret-free operational alert emails to Mailpit SMTP', function (): void {
    $ctx = stream_context_create(['http' => ['method' => 'DELETE', 'timeout' => 5]]);
    @file_get_contents('http://127.0.0.1:8025/api/v1/messages', false, $ctx);

    $app = Application::boot(dirname(__DIR__, 2));
    restore_error_handler();
    restore_exception_handler();

    /** @var MailerInterface $mailer */
    $mailer = $app->container->get(MailerInterface::class);
    $channel = new EmailAlertChannel($mailer);

    $result = $channel->send('ops@utomo.test', 'Provisioning outcome unknown', 'warning', [
        'resource_id' => 'db-alert-1',
        'generation' => 1,
        'status' => 'outcome_unknown',
        'reason_code' => 'driver_ambiguous_failure',
    ]);

    expect($result['delivery_status'])->toBe(AlertDeliveryStatus::Sent->value);
    expect($result['containment_state'])->toBe('separate_from_delivery');

    $messages = (array) json_decode((string) file_get_contents('http://127.0.0.1:8025/api/v1/messages'), true, 512, JSON_THROW_ON_ERROR);
    expect((int) ($messages['total'] ?? 0))->toBeGreaterThanOrEqual(1);

    $messageId = (string) ($messages['messages'][0]['ID'] ?? '');
    expect($messageId)->not->toBe('');
    $detail = (array) json_decode((string) file_get_contents('http://127.0.0.1:8025/api/v1/message/' . $messageId), true, 512, JSON_THROW_ON_ERROR);
    $body = (string) ($detail['Text'] ?? '');
    expect((string) ($detail['Subject'] ?? ''))->toContain('[utomo.app][WARNING] Provisioning outcome unknown');
    expect($body)->toContain('resource_id: db-alert-1');
    expect($body)->toContain('Alert delivery does NOT confirm incident containment.');
});
