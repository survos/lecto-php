<?php

declare(strict_types=1);

namespace Survos\Lecto\Exception;

/** 429: too many requests (or too many in parallel for the plan). `retryAfter` is the Retry-After header in seconds, when sent. */
final class RateLimitException extends ApiException
{
    /** @param array<string, string> $details */
    public function __construct(int $statusCode, array $details = [], string $body = '', public readonly ?int $retryAfter = null)
    {
        parent::__construct($statusCode, $details, $body);
    }
}
