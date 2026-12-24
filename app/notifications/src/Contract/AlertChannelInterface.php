<?php

declare(strict_types=1);

namespace App\Notifications\Contract;

interface AlertChannelInterface
{
    public function channelName(): string;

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
    ): array;
}
