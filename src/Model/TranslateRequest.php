<?php

declare(strict_types=1);

namespace Survos\Lecto\Model;

use Survos\Lecto\Exception\InvalidRequestException;

/**
 * POST /v2/translate/text: LLM translation of several texts into one or more target languages.
 *
 * `context` applies to the whole batch (a product or collection name); `notes` are per text, parallel to `texts`.
 * Billing (Lecto, Nov 2026): the characters of texts, context, notes and glossary terms, times the number of
 * targets, plus a fixed 100 characters per request.
 */
final readonly class TranslateRequest
{
    /**
     * @param list<string>      $texts
     * @param list<string>      $to           target language codes: ISO-639-1 or BCP-47 (de, pt-BR, zh-TW)
     * @param list<string>|null $notes        one per text
     * @param list<Dictionary>  $dictionaries
     */
    public function __construct(
        public array $texts,
        public array $to,
        public ?string $from = null,
        public ?string $context = null,
        public ?array $notes = null,
        public ?Formality $formality = null,
        public array $dictionaries = [],
    ) {
        if ([] === $texts || !array_is_list($texts)) {
            throw new InvalidRequestException('texts must be a non-empty list.');
        }
        if ([] === $to || !array_is_list($to)) {
            throw new InvalidRequestException('to must be a non-empty list of target language codes.');
        }
        if (null !== $notes && (!array_is_list($notes) || count($notes) !== count($texts))) {
            throw new InvalidRequestException(sprintf('notes must be parallel to texts: %d notes for %d texts.', count($notes), count($texts)));
        }
    }

    /** One text, one target. */
    public static function single(string $text, string $to, ?string $from = null, ?string $context = null): self
    {
        return new self([$text], [$to], $from, $context);
    }

    /**
     * The same request for a slice of the texts (and their notes), for one batch of targets.
     *
     * @param list<string> $to
     */
    public function slice(int $offset, int $length, array $to): self
    {
        return new self(
            array_slice($this->texts, $offset, $length),
            $to,
            $this->from,
            $this->context,
            null === $this->notes ? null : array_slice($this->notes, $offset, $length),
            $this->formality,
            $this->dictionaries,
        );
    }

    /** @return array<string, mixed> the JSON body */
    public function toArray(): array
    {
        return array_filter([
            'texts' => $this->texts,
            'to' => $this->to,
            'from' => self::isAuto($this->from) ? null : $this->from,
            'context' => $this->context,
            'notes' => $this->notes,
            'formality' => $this->formality?->value,
            'dictionaries' => [] === $this->dictionaries ? null : array_map(static fn (Dictionary $d): array => $d->toArray(), $this->dictionaries),
        ], static fn (mixed $v): bool => null !== $v);
    }

    /** Characters Lecto counts for this request, before the per-request fixed charge. */
    public function characters(): int
    {
        $chars = array_sum(array_map('mb_strlen', $this->texts)) + mb_strlen((string) $this->context) + array_sum(array_map('mb_strlen', $this->notes ?? []));
        foreach ($this->dictionaries as $dictionary) {
            foreach ($dictionary->entries as $source => $target) {
                $chars += mb_strlen($source) + mb_strlen($target);
            }
        }

        return $chars;
    }

    private static function isAuto(?string $from): bool
    {
        return null === $from || '' === $from || 'auto' === strtolower($from);
    }
}
