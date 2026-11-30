<?php

declare(strict_types=1);

namespace Survos\Lecto\Model;

/** The translations into one target language, in the order of the request's texts. */
final readonly class Translation
{
    /** @param list<string> $translated */
    public function __construct(
        public string $to,
        public array $translated,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self((string) ($data['to'] ?? ''), array_values(array_map('strval', (array) ($data['translated'] ?? []))));
    }
}
