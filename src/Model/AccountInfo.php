<?php

declare(strict_types=1);

namespace Survos\Lecto\Model;

final readonly class AccountInfo
{
    public function __construct(
        public string $plan,
        public string $planStatus,
        /** Characters translated in the current period. */
        public int $usage,
        /** Characters included in the period; overage pricing applies beyond it. 0 when the plan has no set limit. */
        public int $usageLimit,
        public ?\DateTimeImmutable $periodStart,
        public ?\DateTimeImmutable $periodEnd,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['plan'] ?? ''),
            (string) ($data['plan_status'] ?? ''),
            (int) ($data['usage'] ?? 0),
            (int) ($data['usage_limit'] ?? 0),
            self::date($data['current_period_start'] ?? null),
            self::date($data['current_period_end'] ?? null),
        );
    }

    /** Characters left in the period, or null when the plan reports no limit. */
    public function remaining(): ?int
    {
        return $this->usageLimit > 0 ? max(0, $this->usageLimit - $this->usage) : null;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        // A plan with no billing period reports the zero time, 0001-01-01T00:00:00Z.
        if (!is_string($value) || '' === $value || str_starts_with($value, '0001-')) {
            return null;
        }

        return new \DateTimeImmutable($value);
    }
}
