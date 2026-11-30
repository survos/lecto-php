<?php

declare(strict_types=1);

namespace Survos\Lecto\Model;

final readonly class Language
{
    public function __construct(
        /** ISO 639-1 usually; ISO-639-2 or BCP-47 in some cases (ceb, zh-TW). */
        public string $code,
        public string $displayName,
        public bool $source,
        public bool $target,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self((string) $data['language_code'], (string) ($data['display_name'] ?? $data['language_code']), (bool) ($data['support_source'] ?? true), (bool) ($data['support_target'] ?? true));
    }
}
