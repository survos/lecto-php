<?php

declare(strict_types=1);

namespace Survos\Lecto\Exception;

/**
 * The API answered with an error status. `details` is Lecto's per-field error map, e.g.
 * ['text' => 'invalid source text. Less than 1 character or more than 5000 characters are not allowed.', 'message' => 'invalid input in request'].
 */
class ApiException extends LectoException
{
    /** @param array<string, string> $details */
    public function __construct(
        public readonly int $statusCode,
        public readonly array $details = [],
        public readonly string $body = '',
    ) {
        $message = $details['message'] ?? '';
        $fields = array_filter($details, static fn (string $v, string $k): bool => 'message' !== $k && 'valid' !== $v, ARRAY_FILTER_USE_BOTH);
        parent::__construct(sprintf('Lecto API error %d%s%s', $statusCode, '' === $message ? '' : ': '.$message,
            [] === $fields ? '' : ' ('.implode('; ', array_map(static fn (string $k, string $v): string => "$k: $v", array_keys($fields), $fields)).')'), $statusCode);
    }
}
