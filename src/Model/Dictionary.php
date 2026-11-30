<?php

declare(strict_types=1);

namespace Survos\Lecto\Model;

use Survos\Lecto\Exception\InvalidRequestException;

/**
 * A per-request glossary for one language pair (v2 `dictionaries`). Map a term to itself to keep it untranslated,
 * the usual way to protect proper nouns: ['Bill Clinton' => 'Bill Clinton'].
 */
final readonly class Dictionary
{
    /** @param array<string, string> $entries source term => target term */
    public function __construct(
        public string $sourceLang,
        public string $targetLang,
        public array $entries,
    ) {
        if ([] === $entries) {
            throw new InvalidRequestException('A dictionary needs at least one entry.');
        }
        foreach ($entries as $source => $target) {
            if (1 === preg_match('/[\t\r\n]/', $source.$target)) {
                throw new InvalidRequestException(sprintf('Dictionary terms cannot contain tabs or newlines: "%s".', $source));
            }
        }
    }

    /** Terms that must come out unchanged in the target language, e.g. names. @param list<string> $terms */
    public static function keep(string $sourceLang, string $targetLang, array $terms): self
    {
        return new self($sourceLang, $targetLang, array_combine($terms, $terms));
    }

    /** @return array{source_lang: string, target_lang: string, entries: string, entries_format: string} */
    public function toArray(): array
    {
        $lines = [];
        foreach ($this->entries as $source => $target) {
            $lines[] = $source."\t".$target;
        }

        return ['source_lang' => $this->sourceLang, 'target_lang' => $this->targetLang, 'entries' => implode("\n", $lines), 'entries_format' => 'tsv'];
    }
}
