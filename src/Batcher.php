<?php

declare(strict_types=1);

namespace Survos\Lecto;

use Survos\Lecto\Model\TranslateRequest;
use Survos\Lecto\Model\TranslateResponse;
use Survos\Lecto\Model\Translation;

/**
 * Translates any number of texts into any number of languages within a plan's per-request limits.
 *
 * Texts are packed, in order, into as few requests as the character limit allows (Lecto bills a fixed 100
 * characters per request, so fewer, fuller requests cost less); per-text notes follow their texts; targets
 * are split by the plan's targets-per-request limit. A text longer than the limit goes alone and the API
 * decides. Results come back merged, in the original order, as one {@see TranslateResponse}.
 *
 * Requests are sent one after another. For parallel sending, iterate {@see requests()} yourself and stay
 * within {@see Plan::maxParallelRequests()}.
 */
final readonly class Batcher
{
    public int $maxCharacters;
    public int $maxTargets;

    public function __construct(
        private LectoClient $client,
        Plan $plan = Plan::PayAsYouGo,
        ?int $maxCharacters = null,
        ?int $maxTargets = null,
    ) {
        $this->maxCharacters = $maxCharacters ?? $plan->maxCharactersPerRequest();
        $this->maxTargets = $maxTargets ?? $plan->maxTargetsPerRequest();
        if ($this->maxCharacters < 1 || $this->maxTargets < 1) {
            throw new \InvalidArgumentException('Limits must be positive.');
        }
    }

    public function translate(TranslateRequest $request): TranslateResponse
    {
        /** @var array<string, list<string>> $byTarget */
        $byTarget = array_fill_keys($request->to, []);
        $characters = $requests = 0;
        $from = null;
        foreach ($this->requests($request) as $part) {
            $response = $this->client->translate($part);
            ++$requests;
            $characters += $response->translatedCharacters;
            $from ??= $response->from;
            foreach ($part->to as $to) {
                array_push($byTarget[$to], ...$response->texts($to));
            }
        }

        return new TranslateResponse(
            $from ?? 'auto',
            $characters,
            array_map(static fn (string $to, array $texts): Translation => new Translation($to, $texts), array_keys($byTarget), array_values($byTarget)),
            $requests,
        );
    }

    /**
     * The requests {@see translate()} sends, in order.
     *
     * @return \Generator<int, TranslateRequest>
     */
    public function requests(TranslateRequest $request): \Generator
    {
        foreach (array_chunk($request->to, $this->maxTargets) as $targets) {
            foreach ($this->chunks($request->texts) as [$offset, $length]) {
                yield $request->slice($offset, $length, $targets);
            }
        }
    }

    /**
     * @param list<string> $texts
     *
     * @return list<array{int, int}> [offset, length]
     */
    private function chunks(array $texts): array
    {
        $chunks = [];
        $start = 0;
        $size = 0;
        foreach ($texts as $i => $text) {
            $length = mb_strlen($text);
            if ($i > $start && $size + $length > $this->maxCharacters) {
                $chunks[] = [$start, $i - $start];
                $start = $i;
                $size = 0;
            }
            $size += $length;
        }
        $chunks[] = [$start, count($texts) - $start];

        return $chunks;
    }
}
