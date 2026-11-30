<?php

declare(strict_types=1);

namespace Survos\Lecto\Tests;

use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Survos\Lecto\Batcher;
use Survos\Lecto\Exception\AuthenticationException;
use Survos\Lecto\Exception\InvalidRequestException;
use Survos\Lecto\Exception\RateLimitException;
use Survos\Lecto\LectoClient;
use Survos\Lecto\Model\Dictionary;
use Survos\Lecto\Model\Formality;
use Survos\Lecto\Model\JsonTranslateRequest;
use Survos\Lecto\Model\TranslateRequest;
use Survos\Lecto\Plan;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\HttpClient\Response\MockResponse;

final class LectoClientTest extends TestCase
{
    /** @var list<array{method: string, url: string, headers: array<string, list<string>>, body: ?array<string, mixed>}> */
    private array $calls = [];

    /** A Lecto stand-in that upper-cases every text, per target, the way the API shapes its answer. */
    private function lecto(string $key = 'k3y', string $baseUri = LectoClient::BASE_URI): LectoClient
    {
        $mock = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $body = isset($options['body']) && '' !== $options['body'] ? json_decode((string) $options['body'], true, flags: JSON_THROW_ON_ERROR) : null;
            $headers = [];
            foreach ($options['headers'] as $line) {
                [$name, $value] = explode(': ', $line, 2);
                $headers[strtolower($name)][] = $value;
            }
            $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

            return new MockResponse(json_encode(match (parse_url($url, PHP_URL_PATH)) {
                '/v2/translate/text' => [
                    'from' => $body['from'] ?? 'auto',
                    'translated_characters' => array_sum(array_map('mb_strlen', $body['texts'])) * count($body['to']),
                    'translations' => array_map(static fn (string $to): array => ['to' => $to, 'translated' => array_map(static fn (string $t): string => mb_strtoupper($t).'@'.$to, $body['texts'])], $body['to']),
                ],
                '/v1/detect/text' => ['detected_languages' => array_fill(0, count($body['texts']), 'hu'), 'original_characters' => 9],
                '/v1/translate/languages' => ['languages' => [['language_code' => 'pt-BR', 'display_name' => 'Portuguese (Brazil)', 'support_source' => true, 'support_target' => true]]],
                '/v1/account/info' => ['plan' => 'FREE_TRIAL', 'plan_status' => '', 'current_period_start' => '0001-01-01T00:00:00Z', 'current_period_end' => '0001-01-01T00:00:00Z', 'usage' => 0, 'usage_limit' => 0],
                '/v1/translate/json' => ['from' => 'en', 'translated_characters' => 30, 'translations' => [['to' => 'es', 'translated' => ['{"team":{"name":"Lakers","summary":"Uno de los mejores"}}']]]],
            }, JSON_THROW_ON_ERROR));
        });

        return new LectoClient(new Psr18Client($mock), $key, baseUri: $baseUri);
    }

    #[Test]
    public function translateSendsTheV2BodyWithTheKey(): void
    {
        $response = $this->lecto()->translate(new TranslateRequest(
            texts: ['Checkout', 'Add to cart'],
            to: ['de', 'es'],
            from: 'en',
            context: 'Fashion e-commerce checkout flow',
            notes: ['Button on the cart page', 'Button on the product page'],
            formality: Formality::Less,
            dictionaries: [new Dictionary('en', 'de', ['Cart' => 'Warenkorb', 'Checkout' => 'Kasse'])],
        ));

        self::assertSame('POST', $this->calls[0]['method']);
        self::assertSame('https://api.lecto.ai/v2/translate/text', $this->calls[0]['url']);
        self::assertSame(['k3y'], $this->calls[0]['headers']['x-api-key']);
        self::assertSame([
            'texts' => ['Checkout', 'Add to cart'],
            'to' => ['de', 'es'],
            'from' => 'en',
            'context' => 'Fashion e-commerce checkout flow',
            'notes' => ['Button on the cart page', 'Button on the product page'],
            'formality' => 'prefer_less',
            'dictionaries' => [['source_lang' => 'en', 'target_lang' => 'de', 'entries' => "Cart\tWarenkorb\nCheckout\tKasse", 'entries_format' => 'tsv']],
        ], $this->calls[0]['body']);
        self::assertSame(['de', 'es'], $response->targets());
        self::assertSame(['CHECKOUT@es', 'ADD TO CART@es'], $response->texts('es'));
    }

    #[Test]
    public function autoSourceIsLeftOutAndOneTextHasAShortcut(): void
    {
        $response = $this->lecto()->translate(TranslateRequest::single('hola', 'en', 'auto'));

        self::assertArrayNotHasKey('from', $this->calls[0]['body']);
        self::assertSame('auto', $response->from);
        self::assertSame('HOLA@en', $response->text());
    }

    #[Test]
    public function requestsAreCheckedBeforeSending(): void
    {
        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('2 notes for 1 texts');
        new TranslateRequest(['one'], ['de'], notes: ['a', 'b']);
    }

    #[Test]
    public function aKeepDictionaryProtectsNames(): void
    {
        self::assertSame("Bill Clinton\tBill Clinton\nGeorge Bush\tGeorge Bush", Dictionary::keep('en', 'es', ['Bill Clinton', 'George Bush'])->toArray()['entries']);
    }

    #[Test]
    public function detectLanguagesAccountAndJson(): void
    {
        $client = $this->lecto();

        self::assertSame(['hu', 'hu'], $client->detect('Jó napot', 'Köszönöm')->detectedLanguages);
        self::assertSame('pt-BR', $client->languages()[0]->code);
        $account = $client->account();
        self::assertSame('FREE_TRIAL', $account->plan);
        self::assertNull($account->periodStart, 'the zero time means no period');
        self::assertNull($account->remaining());

        $json = $client->translateJson(new JsonTranslateRequest(['team' => ['name' => 'Lakers', 'summary' => 'One of the best']], ['es'], 'en', ['team.name']));
        self::assertSame(['team.name'], $this->calls[3]['body']['protected_keys']);
        self::assertSame('{"team":{"name":"Lakers","summary":"One of the best"}}', $this->calls[3]['body']['json']);
        self::assertSame(['team' => ['name' => 'Lakers', 'summary' => 'Uno de los mejores']], $json->document('es'));
    }

    #[Test]
    public function rapidApiUsesItsHostAndHeaders(): void
    {
        $this->lecto('r4pid', LectoClient::RAPIDAPI_BASE_URI)->translate(TranslateRequest::single('hola', 'en'));

        self::assertStringStartsWith('https://lecto-translation.p.rapidapi.com/', $this->calls[0]['url']);
        self::assertSame(['r4pid'], $this->calls[0]['headers']['x-rapidapi-key']);
        self::assertSame(['lecto-translation.p.rapidapi.com'], $this->calls[0]['headers']['x-rapidapi-host']);
        self::assertArrayNotHasKey('x-api-key', $this->calls[0]['headers']);
    }

    #[Test]
    public function errorsAreTyped(): void
    {
        $client = fn (int $status, array $headers = []): LectoClient => new LectoClient(new Psr18Client(new MockHttpClient(new MockResponse(
            '{"status":'.$status.',"details":{"from":"valid","to":"valid","text":"invalid source text. More than 5000 characters are not allowed.","message":"invalid input in request"}}',
            ['http_code' => $status, 'response_headers' => $headers],
        ))), 'k');

        try {
            $client(429, ['Retry-After' => '7'])->translate(TranslateRequest::single('x', 'de'));
            self::fail('expected a rate limit');
        } catch (RateLimitException $e) {
            self::assertSame(7, $e->retryAfter);
            self::assertStringContainsString('text: invalid source text', $e->getMessage());
            self::assertStringNotContainsString('from: valid', $e->getMessage());
        }

        $this->expectException(AuthenticationException::class);
        $client(401)->account();
    }

    #[Test]
    public function batcherPacksTextsAndTargetsToThePlanAndKeepsOrder(): void
    {
        $texts = [str_repeat('a', 600), str_repeat('b', 300), str_repeat('c', 200), 'd', str_repeat('e', 1500)];
        $response = (new Batcher($this->lecto(), Plan::PayAsYouGo))->translate(new TranslateRequest(
            texts: $texts,
            to: ['de', 'es', 'fr'],
            from: 'en',
            notes: ['n1', 'n2', 'n3', 'n4', 'n5'],
        ));

        // 1000 characters and 2 targets per request: texts in 3 chunks, targets in 2 groups.
        self::assertSame(6, $response->requests);
        self::assertSame([['de', 'es'], ['de', 'es'], ['de', 'es'], ['fr'], ['fr'], ['fr']], array_column(array_column($this->calls, 'body'), 'to'));
        self::assertSame([['n1', 'n2'], ['n3', 'n4'], ['n5']], array_column(array_slice(array_column($this->calls, 'body'), 0, 3), 'notes'));
        foreach (['de', 'es', 'fr'] as $to) {
            self::assertSame(array_map(static fn (string $t): string => strtoupper($t).'@'.$to, $texts), $response->texts($to));
        }
        self::assertSame(2601 * 3, $response->translatedCharacters);
    }

    #[Test]
    public function aBiggerPlanMeansFewerRequests(): void
    {
        $response = (new Batcher($this->lecto(), Plan::Business))->translate(new TranslateRequest(array_fill(0, 10, str_repeat('x', 700)), ['de', 'es', 'fr']));

        self::assertSame(1, $response->requests);
    }

    #[Test]
    public function createFindsTheInstalledClientAndTranslateTextIsOneString(): void
    {
        $client = LectoClient::create('k3y', new Psr18Client(new MockHttpClient(new MockResponse('{"from":"en","translated_characters":13,"translations":[{"to":"es","translated":["¡Hola, mundo!"]}]}'))));

        self::assertSame('¡Hola, mundo!', $client->translateText('Hello, world!', to: 'es', from: 'en'));
        self::assertInstanceOf(LectoClient::class, LectoClient::create('k3y'), 'discovery finds a PSR-18 client and factories');
    }

    #[Test]
    public function guzzleWorksWithItsOwnFactories(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], '{"from":"en","translated_characters":5,"translations":[{"to":"de","translated":["Hallo"]}]}')]));
        $stack->push(\GuzzleHttp\Middleware::history($history));
        $client = new LectoClient(new Guzzle(['handler' => $stack]), 'k3y', new HttpFactory(), new HttpFactory());

        self::assertSame('Hallo', $client->translate(TranslateRequest::single('Hello', 'de', 'en'))->text());
        self::assertSame('k3y', $history[0]['request']->getHeaderLine('X-API-Key'));
        self::assertSame('{"texts":["Hello"],"to":["de"],"from":"en"}', (string) $history[0]['request']->getBody());
    }
}
