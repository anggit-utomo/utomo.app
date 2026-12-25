<?php

declare(strict_types=1);

namespace App\StudioInsights\ValueObject;

use App\StudioInsights\Enum\MetricState;

readonly class TruthfulMetric
{
    public function __construct(
        public MetricState $state,
        public int|float|string|null $value = null,
        public ?string $unit = null,
        public ?string $reason = null,
    ) {}

    public static function value(int|float|string $value, ?string $unit = null): self
    {
        return new self(MetricState::Value, $value, $unit, null);
    }

    public static function absent(string $reason): self
    {
        return new self(MetricState::Absent, null, null, $reason);
    }

    public static function stale(string $reason): self
    {
        return new self(MetricState::Stale, null, null, $reason);
    }

    public static function denied(string $reason): self
    {
        return new self(MetricState::Denied, null, null, $reason);
    }

    public static function unknown(string $reason): self
    {
        return new self(MetricState::Unknown, null, null, $reason);
    }

    /**
     * @return array{state: string, value: int|float|string|null, unit: ?string, reason: ?string}
     */
    public function toArray(): array
    {
        return [
            'state' => $this->state->value,
            'value' => $this->value,
            'unit' => $this->unit,
            'reason' => $this->reason,
        ];
    }
}
