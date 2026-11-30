<?php

declare(strict_types=1);

namespace Survos\Lecto\Model;

final readonly class DetectResponse
{
    /** @param list<string> $detectedLanguages one per text, in order */
    public function __construct(
        public array $detectedLanguages,
        public int $originalCharacters,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(array_values(array_map('strval', (array) ($data['detected_languages'] ?? []))), (int) ($data['original_characters'] ?? 0));
    }
}
