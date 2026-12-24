<?php

declare(strict_types=1);

use App\Notifications\Enum\AlertDeliveryStatus;
use App\Notifications\Exception\AlertPayloadException;
use App\Notifications\Service\EmailAlertChannel;
use Marko\Mail\Contracts\MailerInterface;
use Marko\Mail\Message;

function stubMailer(bool $succeed = true): MailerInterface
{
    return new class($succeed) implements MailerInterface {
        public function __construct(private readonly bool $succeed) {}

        public function send(Message $message): bool
        {
            return $this->succeed;
        }

        public function sendRaw(string $to, string $raw): bool
        {
            return $this->succeed;
        }
    };
}

it('rejects forbidden secret keys and non-allowlisted keys in alert payloads', function (string $badKey): void {
    $channel = new EmailAlertChannel(stubMailer());

    expect(fn () => $channel->send('ops@utomo.test', 'Test', 'high', [$badKey => 'value']))
        ->toThrow(AlertPayloadException::class);
})->with(['password', 'sql', 'token', 'secret', 'credential', 'rows', 'arbitrary_key']);

it('rejects non-scalar context values and CR/LF header injection', function (): void {
    $channel = new EmailAlertChannel(stubMailer());

    expect(fn () => $channel->send('ops@utomo.test', 'Test', 'high', ['resource_id' => ['nested']]))
        ->toThrow(AlertPayloadException::class, 'unsupported value type');

    expect(fn () => $channel->send('ops@utomo.test', "Test\r\nBcc: evil@example.com", 'high'))
        ->toThrow(AlertPayloadException::class, 'must not contain newline characters');

    expect(fn () => $channel->send('ops@utomo.test', 'Test', "high\nX-Injected: 1"))
        ->toThrow(AlertPayloadException::class, 'must not contain newline characters');
});

it('keeps delivery status strictly separate from incident containment', function (): void {
    $channel = new EmailAlertChannel(stubMailer(true));
    $result = $channel->send('ops@utomo.test', 'Ambiguous outcome', 'warning', [
        'resource_id' => 'db-1',
        'generation' => 1,
        'status' => 'outcome_unknown',
    ]);

    expect($result['channel'])->toBe('email');
    expect($result['delivery_status'])->toBe(AlertDeliveryStatus::Sent->value);
    expect($result['containment_state'])->toBe('separate_from_delivery');
});
