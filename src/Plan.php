<?php

declare(strict_types=1);

namespace Survos\Lecto;

/**
 * Lecto's plans and the per-request limits that shape batching (lecto.ai/pricing, November 2026).
 * Lecto may change these; {@see Batcher} also takes explicit limits.
 */
enum Plan: string
{
    case PayAsYouGo = 'payg';
    case Flexible = 'flexible';
    case Sandbox = 'sandbox';
    case Growth = 'growth';
    case Business = 'business';

    /** Characters of source text in one request. */
    public function maxCharactersPerRequest(): int
    {
        return match ($this) {
            self::PayAsYouGo, self::Flexible => 1000,
            self::Sandbox => 2000,
            self::Growth => 5000,
            self::Business => 7500,
        };
    }

    /** Target languages in one request. */
    public function maxTargetsPerRequest(): int
    {
        return match ($this) {
            self::PayAsYouGo, self::Flexible => 2,
            self::Sandbox => 3,
            self::Growth => 4,
            self::Business => 5,
        };
    }

    public function maxParallelRequests(): int
    {
        return match ($this) {
            self::PayAsYouGo, self::Flexible => 2,
            self::Sandbox => 4,
            self::Growth => 6,
            self::Business => 8,
        };
    }

    /** Characters included per month; null for pay-as-you-go credits. */
    public function monthlyCharacters(): ?int
    {
        return match ($this) {
            self::PayAsYouGo => null,
            self::Flexible => 1_000_000,
            self::Sandbox => 14_000_000,
            self::Growth => 200_000_000,
            self::Business => 750_000_000,
        };
    }
}
