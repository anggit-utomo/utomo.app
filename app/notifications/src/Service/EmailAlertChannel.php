<?php

declare(strict_types=1);

namespace App\Notifications\Service;

use App\Notifications\Contract\AlertChannelInterface;
use App\Notifications\Enum\AlertDeliveryStatus;
use App\Notifications\Exception\AlertPayloadException;
use Marko\Mail\Contracts\MailerInterface;
use Marko\Mail\Message;
use Throwable;

class EmailAlertChannel implements AlertChannelInterface
{
    /** @var list<string> */
    private const array FORBIDDEN_KEY_FRAGMENTS = [
        'password',
        'passwd',
        'secret',
        'token',
        'sql',
        'query',
        'row',
        'credential',
        'private_key',
        'card',
        'cvv',
    ];

    /** @var list<string> */
    private const array ALLOWED_KEYS = [
        'resource_id',
        'generation',
        'status',
        'reason_code',
        'severity',
        'event_type',
    ];

    public function __construct(
        private readonly MailerInterface $mailer,
    ) {}

    public function channelName(): string
    {
        return 'email';
    }

    /**
     * @param array<string, string|int|bool|null> $context
     * @return array{
     *     channel: string,
     *     delivery_status: string,
     *     containment_state: string
     * }
     */
    public function send(
        string $recipient,
        string $subject,
        string $severity,
        array $context = [],
    ): array {
        $safeContext = $this->sanitizeContext($context);

        $lines = [
            sprintf('Severity: %s', strtoupper($severity)),
            'Note: Alert delivery does NOT confirm incident containment.',
        ];
        foreach ($safeContext as $key => $value) {
            $lines[] = sprintf('%s: %s', $key, is_bool($value) ? ($value ? 'true' : 'false') : (string) ($value ?? 'null'));
        }

        $message = Message::create()
            ->to($recipient)
            ->subject(sprintf('[utomo.app][%s] %s', strtoupper($severity), $subject))
            ->text(implode("\n", $lines));

        try {
            $ok = $this->mailer->send($message);
            $status = $ok ? AlertDeliveryStatus::Sent : AlertDeliveryStatus::Failed;
        } catch (Throwable) {
            $status = AlertDeliveryStatus::Failed;
        }

        return [
            'channel' => $this->channelName(),
            'delivery_status' => $status->value,
            // Delivery/ACK is strictly separate from incident containment.
            'containment_state' => 'separate_from_delivery',
        ];
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, string|int|bool|null>
     */
    private function sanitizeContext(array $context): array
    {
        $clean = [];
        foreach ($context as $key => $value) {
            $lower = strtolower((string) $key);

            foreach (self::FORBIDDEN_KEY_FRAGMENTS as $fragment) {
                if (str_contains($lower, $fragment)) {
                    throw AlertPayloadException::forbiddenKey((string) $key);
                }
            }

            if (!in_array($lower, self::ALLOWED_KEYS, true)) {
                throw AlertPayloadException::nonAllowlistedKey((string) $key);
            }

            $clean[$lower] = is_string($value) || is_int($value) || is_bool($value) || $value === null
                ? $value
                : (string) $value;
        }

        return $clean;
    }
}
