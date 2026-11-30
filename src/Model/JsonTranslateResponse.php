<?php

declare(strict_types=1);

namespace Survos\Lecto\Model;

use Survos\Lecto\Exception\LectoException;

final readonly class JsonTranslateResponse
{
    /** @param array<string, array<mixed>> $documents target language => translated document */
    public function __construct(
        public string $from,
        public int $translatedCharacters,
        public array $documents,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $documents = [];
        foreach ((array) ($data['translations'] ?? []) as $translation) {
            $json = $translation['translated'][0] ?? null;
            $documents[(string) $translation['to']] = is_string($json) ? (array) json_decode($json, true, flags: JSON_THROW_ON_ERROR) : (array) $json;
        }

        return new self((string) ($data['from'] ?? ''), (int) ($data['translated_characters'] ?? 0), $documents);
    }

    /** @return array<mixed> */
    public function document(string $to): array
    {
        return $this->documents[$to] ?? throw new LectoException(sprintf('No translation into "%s".', $to));
    }
}
