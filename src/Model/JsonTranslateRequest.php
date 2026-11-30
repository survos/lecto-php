<?php

declare(strict_types=1);

namespace Survos\Lecto\Model;

use Survos\Lecto\Exception\InvalidRequestException;

/**
 * POST /v1/translate/json: translate a JSON document's values, keeping its keys and structure.
 * Billing counts the whole document (keys included) per target.
 */
final readonly class JsonTranslateRequest
{
    /**
     * @param array<mixed> $json          the document, as an array (it is encoded for you)
     * @param list<string> $to
     * @param list<string> $protectedKeys dotted paths not to translate, e.g. "team.name"
     */
    public function __construct(
        public array $json,
        public array $to,
        public string $from,
        public array $protectedKeys = [],
    ) {
        if ([] === $to || '' === $from) {
            throw new InvalidRequestException('JSON translation needs a source language and at least one target.');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'json' => json_encode($this->json, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'to' => $this->to,
            'from' => $this->from,
            'protected_keys' => [] === $this->protectedKeys ? null : $this->protectedKeys,
        ], static fn (mixed $v): bool => null !== $v);
    }
}
