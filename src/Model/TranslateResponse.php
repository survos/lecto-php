<?php

declare(strict_types=1);

namespace Survos\Lecto\Model;

use Survos\Lecto\Exception\LectoException;

final readonly class TranslateResponse
{
    /**
     * @param string            $from                 the source language sent, or "auto" when Lecto detected it
     * @param int               $translatedCharacters characters Lecto reports for the request(s)
     * @param list<Translation> $translations         one per target language
     * @param int               $requests             HTTP requests made (more than 1 when {@see \Survos\Lecto\Batcher} split the work)
     */
    public function __construct(
        public string $from,
        public int $translatedCharacters,
        public array $translations,
        public int $requests = 1,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['from'] ?? 'auto'),
            (int) ($data['translated_characters'] ?? 0),
            array_map(static fn (array $t): Translation => Translation::fromArray($t), array_values(array_filter((array) ($data['translations'] ?? []), 'is_array'))),
        );
    }

    /** @return list<string> the target language codes */
    public function targets(): array
    {
        return array_map(static fn (Translation $t): string => $t->to, $this->translations);
    }

    /** @return list<string> the translations into one target language, in text order */
    public function texts(string $to): array
    {
        foreach ($this->translations as $translation) {
            if ($translation->to === $to) {
                return $translation->translated;
            }
        }
        throw new LectoException(sprintf('No translations into "%s" (got: %s).', $to, implode(', ', $this->targets())));
    }

    /** The only translation of a single-text, single-target request. */
    public function text(): string
    {
        if (1 !== count($this->translations) || 1 !== count($this->translations[0]->translated)) {
            throw new LectoException('text() is for one text into one language; use texts($to).');
        }

        return $this->translations[0]->translated[0];
    }
}
