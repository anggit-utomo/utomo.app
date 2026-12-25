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
    case Suspended = 'suspended';
    case Deleted = 'deleted';
    case BackupVerified = 'backup_verified';
    case RestoreVerified = 'restore_verified';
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
            self::Suspended => [
                'key' => $this->value,
                'label' => 'Suspended',
                'tone' => 'warning',
                'description' => 'Role login disabled and active sessions terminated.',
            ],
            self::Deleted => [
                'key' => $this->value,
                'label' => 'Deleted',
                'tone' => 'neutral',
                'description' => 'Database and role physically reclaimed and verified absent.',
            ],
            self::BackupVerified => [
                'key' => $this->value,
                'label' => 'Backup verified',
                'tone' => 'positive',
                'description' => 'Encrypted backup uploaded with verified SHA-256 checksum.',
            ],
            self::RestoreVerified => [
                'key' => $this->value,
                'label' => 'Restore verified',
                'tone' => 'positive',
                'description' => 'Decrypted dump restored and verified in an isolated database.',
            ],
            self::ExpiredGrace => [
                'key' => $this->value,
                'label' => 'Expired (grace)',
                'tone' => 'warning',
                'description' => 'Founding 20 free window ended. No automatic paid charges apply.',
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
            'suspended' => self::Suspended,
            'deleted' => self::Deleted,
            'verified', 'backup_verified' => self::BackupVerified,
            'restored_verified', 'restore_verified' => self::RestoreVerified,
            'expired_grace' => self::ExpiredGrace,
            default => self::Pending,
        };
    }
}
