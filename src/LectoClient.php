<?php

declare(strict_types=1);

namespace Survos\Lecto;

use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Survos\Lecto\Exception\ApiException;
use Survos\Lecto\Exception\AuthenticationException;
use Survos\Lecto\Exception\LectoException;
use Survos\Lecto\Exception\RateLimitException;
use Survos\Lecto\Model\AccountInfo;
use Survos\Lecto\Model\DetectResponse;
use Survos\Lecto\Model\JsonTranslateRequest;
use Survos\Lecto\Model\JsonTranslateResponse;
use Survos\Lecto\Model\Language;
use Survos\Lecto\Model\TranslateRequest;
use Survos\Lecto\Model\TranslateResponse;

/**
 * The Lecto Translation API over any PSR-18 client.
 *
 *     $lecto = LectoClient::create($_ENV['LECTO_API_KEY']);           // uses whichever PSR-18 client is installed
 *     echo $lecto->translateText('Hello, world!', to: 'es');
 *
 *     $lecto = new LectoClient(new Psr18Client(), $key);                // Symfony HttpClient, explicitly
 *     $lecto = new LectoClient(new \GuzzleHttp\Client(), $key, new HttpFactory(), new HttpFactory()); // Guzzle
 *
 * One method per endpoint, one HTTP request per call; {@see Batcher} splits large jobs to fit a plan.
 * Retries and caching are left to the HTTP client and the application.
 */
final readonly class LectoClient
{
    public const string BASE_URI = 'https://api.lecto.ai';
    public const string RAPIDAPI_BASE_URI = 'https://lecto-translation.p.rapidapi.com';

    private RequestFactoryInterface $requests;
    private StreamFactoryInterface $streams;

    /**
     * @param RequestFactoryInterface|null $requestFactory defaults to $http when it is one (Symfony's Psr18Client is)
     * @param StreamFactoryInterface|null  $streamFactory  likewise
     */
    public function __construct(
        private ClientInterface $http,
        #[\SensitiveParameter] private string $apiKey,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        private string $baseUri = self::BASE_URI,
    ) {
        $this->requests = $requestFactory ?? ($http instanceof RequestFactoryInterface ? $http : throw new \InvalidArgumentException('Pass a PSR-17 request factory (the client is not one).'));
        $this->streams = $streamFactory ?? ($http instanceof StreamFactoryInterface ? $http : throw new \InvalidArgumentException('Pass a PSR-17 stream factory (the client is not one).'));
    }

    /**
     * A client over the PSR-18 client and PSR-17 factories installed in the project (Symfony HttpClient, Guzzle,
     * ...), found by php-http/discovery. Pass $http to choose the client yourself.
     */
    public static function create(#[\SensitiveParameter] string $apiKey, ?ClientInterface $http = null, string $baseUri = self::BASE_URI): self
    {
        return new self($http ?? Psr18ClientDiscovery::find(), $apiKey, Psr17FactoryDiscovery::findRequestFactory(), Psr17FactoryDiscovery::findStreamFactory(), $baseUri);
    }

    /** The same API sold through RapidAPI: another host and key header. */
    public static function rapidApi(ClientInterface $http, #[\SensitiveParameter] string $rapidApiKey, ?RequestFactoryInterface $requestFactory = null, ?StreamFactoryInterface $streamFactory = null): self
    {
        return new self($http, $rapidApiKey, $requestFactory, $streamFactory, self::RAPIDAPI_BASE_URI);
    }

    /** POST /v2/translate/text: LLM translation with context, notes, formality and glossaries. */
    public function translate(TranslateRequest $request): TranslateResponse
    {
        $response = TranslateResponse::fromArray($this->send('POST', '/v2/translate/text', $request->toArray()));
        foreach ($response->translations as $translation) {
            if (count($translation->translated) !== count($request->texts)) {
                throw new LectoException(sprintf('Lecto returned %d translations into %s for %d texts.', count($translation->translated), $translation->to, count($request->texts)));
            }
        }

        return $response;
    }

    /** One text into one language: the translated string. For batches, context, notes or glossaries use {@see translate()}. */
    public function translateText(string $text, string $to, ?string $from = null, ?string $context = null): string
    {
        return $this->translate(TranslateRequest::single($text, $to, $from, $context))->text();
    }

    /** POST /v1/translate/json: translate a JSON document's values, keeping its keys. */
    public function translateJson(JsonTranslateRequest $request): JsonTranslateResponse
    {
        return JsonTranslateResponse::fromArray($this->send('POST', '/v1/translate/json', $request->toArray()));
    }

    /** POST /v1/detect/text: the most probable language of each text. */
    public function detect(string ...$texts): DetectResponse
    {
        return DetectResponse::fromArray($this->send('POST', '/v1/detect/text', ['texts' => array_values($texts)]));
    }

    /** @return list<Language> */
    public function languages(): array
    {
        return array_map(static fn (array $l): Language => Language::fromArray($l), array_values((array) ($this->send('GET', '/v1/translate/languages')['languages'] ?? [])));
    }

    /** Plan, status and the current period's usage. */
    public function account(): AccountInfo
    {
        return AccountInfo::fromArray($this->send('GET', '/v1/account/info'));
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, ?array $body = null): array
    {
        $request = $this->requests->createRequest($method, rtrim($this->baseUri, '/').$path)
            ->withHeader('Accept', 'application/json');
        foreach ($this->authHeaders() as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if (null !== $body) {
            $request = $request->withHeader('Content-Type', 'application/json')
                ->withBody($this->streams->createStream(json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
        }

        $response = $this->http->sendRequest($request);
        $content = (string) $response->getBody();
        if ($response->getStatusCode() >= 400) {
            throw $this->error($response, $content);
        }
        $data = json_decode($content, true);
        if (!is_array($data)) {
            throw new LectoException(sprintf('Lecto returned a %d response that is not a JSON object.', $response->getStatusCode()));
        }

        return $data;
    }

    /** @return array<string, string> */
    private function authHeaders(): array
    {
        if (self::RAPIDAPI_BASE_URI === rtrim($this->baseUri, '/')) {
            return ['X-RapidAPI-Key' => $this->apiKey, 'X-RapidAPI-Host' => (string) parse_url($this->baseUri, PHP_URL_HOST)];
        }

        return ['X-API-Key' => $this->apiKey];
    }

    private function error(ResponseInterface $response, string $content): ApiException
    {
        $status = $response->getStatusCode();
        $decoded = json_decode($content, true);
        $details = is_array($decoded) && is_array($decoded['details'] ?? null) ? array_map('strval', $decoded['details']) : [];

        return match (true) {
            401 === $status => new AuthenticationException($status, $details, $content),
            429 === $status => new RateLimitException($status, $details, $content, is_numeric($retry = $response->getHeaderLine('Retry-After')) ? max(0, (int) $retry) : null),
            default => new ApiException($status, $details, $content),
        };
    }
}
