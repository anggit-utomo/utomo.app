<?php

declare(strict_types=1);

namespace App\Ui\Enum;

enum TruthfulStatusBadge: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case OutcomeUnknown = 'outcome_unknown';
    case RevocationVerified = 'revocation_verified';
    case Activated = 'activated';
    case ExpiredGrace = 'expired_grace';

    /**
     * @return array{key: string, label: string, tone: string, description: string}
     */
    public function meta(): array
    {
        return match ($this) {
            self::Pending => [
                'key' => $this->value,
                'label' => 'Pending',
                'tone' => 'neutral',
                'description' => 'Operation accepted and awaiting tenant-plane verification.',
            ],
            self::Ready => [
                'key' => $this->value,
                'label' => 'Ready',
                'tone' => 'positive',
                'description' => 'Provisioning verified with dedicated least-privilege role.',
            ],
            self::OutcomeUnknown => [
                'key' => $this->value,
                'label' => 'Outcome unknown',
                'tone' => 'warning',
                'description' => 'Ambiguous failure detected; automatic retry is blocked until reconciled.',
            ],
            self::RevocationVerified => [
                'key' => $this->value,
                'label' => 'Revocation verified',
                'tone' => 'positive',
                'description' => 'Active sessions terminated and verified at zero remaining.',
            ],
            self::Activated => [
                'key' => $this->value,
                'label' => 'Activated',
                'tone' => 'positive',
                'description' => 'External authenticated PostgreSQL connection observed.',
            ],
            self::ExpiredGrace => [
                'key' => $this->value,
                'label' => 'Expired (grace)',
                'tone' => 'warning',
                'description' => 'Founding 50 free window ended. No automatic paid charges apply.',
            ],
        };
    }

    public static function fromDomainStatus(string $status): self
    {
        return match ($status) {
            'ready', 'succeeded' => self::Ready,
            'outcome_unknown', 'unknown' => self::OutcomeUnknown,
            'revocation_verified' => self::RevocationVerified,
            'activated', 'external_activation' => self::Activated,
            'expired_grace' => self::ExpiredGrace,
            default => self::Pending,
        };
    }
}
