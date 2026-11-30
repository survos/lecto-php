# survos/lecto-php

A PHP client for the [Lecto Translation API](https://lecto.ai/docs), including the LLM-powered v2 endpoint:
context, per-text notes, formality and per-request glossaries.

- **Any PSR-18 HTTP client.** Symfony HttpClient is the reference; Guzzle 7 or any other PSR-18 client works too.
  `LectoClient::create()` finds whichever one you have installed.
- **Typed requests and responses.** Readonly DTOs, enums, PHP 8.4.
- **Batching that fits your plan.** `Batcher` packs any number of texts and target languages into as few requests
  as the plan's limits allow, and gives the results back merged and in order.
- **Typed errors.** Rate limits come with `retryAfter`; Lecto's per-field error details are kept.

Framework integration (configuration, caching, retries, a translation engine interface shared with DeepL, Google
and LibreTranslate) lives in [survos/translator-bundle](https://github.com/survos/translator-bundle).

```bash
composer require survos/lecto-php symfony/http-client nyholm/psr7
```

Composer asks whether to trust the `php-http/discovery` plugin. Either answer works: the plugin only offers to
install a missing HTTP client, and `LectoClient::create()` finds an installed one without it.

## Quick start

```php
use Survos\Lecto\LectoClient;

$lecto = LectoClient::create($_ENV['LECTO_API_KEY']);

echo $lecto->translateText('Hello, world!', to: 'es');   // ¡Hola, mundo!
```

## Translate many texts, with context

```php
use Survos\Lecto\Model\{Dictionary, Formality, TranslateRequest};

$response = $lecto->translate(new TranslateRequest(
    texts: ['Checkout', 'Add to cart'],
    to: ['de', 'es'],
    from: 'en',
    context: 'Fashion e-commerce checkout flow',          // applies to every text
    notes: ['Button on the cart page', 'Button on the product page'],   // one per text
    formality: Formality::Less,
    dictionaries: [new Dictionary('en', 'de', ['Cart' => 'Warenkorb', 'Checkout' => 'Kasse'])],
));

$response->texts('de');            // ['Zur Kasse', 'In den Warenkorb']
$response->translatedCharacters;   // what Lecto counted
```

### Keep names as they are

Machine translation likes to turn "Bill Clinton" into "Cuenta Clinton". A glossary entry that maps a term to itself
keeps it:

```php
Dictionary::keep('en', 'es', ['Bill Clinton', 'George Bush'])
```

## Batches larger than one request

Each Lecto plan caps the characters and the target languages in one request. `Batcher` splits the work to fit,
keeping each text's note with it, and merges the answers:

```php
use Survos\Lecto\{Batcher, Plan};

$response = (new Batcher($lecto, Plan::Sandbox))->translate(new TranslateRequest(
    texts: $thousandsOfTitles,
    to: ['es', 'de', 'fr', 'it'],
    from: 'en',
));

$response->texts('fr');   // in the same order as $thousandsOfTitles
$response->requests;      // how many HTTP requests it took
```

Lecto bills a fixed 100 characters per v2 request, so fuller requests cost less. `Batcher::requests()` yields the
requests without sending them, for parallel sending within `Plan::maxParallelRequests()`.

| Plan | Characters per request | Targets per request | Parallel requests | Characters per month |
|---|---|---|---|---|
| `PayAsYouGo` | 1,000 | 2 | 2 | (credits) |
| `Flexible` | 1,000 | 2 | 2 | 1M |
| `Sandbox` | 2,000 | 3 | 4 | 14M |
| `Growth` | 5,000 | 4 | 6 | 200M |
| `Business` | 7,500 | 5 | 8 | 750M |

(From lecto.ai/pricing, November 2026. Explicit limits: `new Batcher($lecto, maxCharacters: 3000, maxTargets: 3)`.)

## Other endpoints

```php
$lecto->detect('Jó napot kívánok', 'Dobrý den')->detectedLanguages;   // ['hu', 'cs']
$lecto->languages();                                                   // list<Language>
$lecto->account();                                                     // plan, usage, usageLimit, period

// v1 JSON translation: values are translated, keys and structure kept.
use Survos\Lecto\Model\JsonTranslateRequest;
$lecto->translateJson(new JsonTranslateRequest($document, to: ['es'], from: 'en', protectedKeys: ['team.name']))
    ->document('es');
```

## Choosing the HTTP client

```php
// Symfony HttpClient with your own options: Psr18Client is the client and both PSR-17 factories.
$lecto = new LectoClient(new Psr18Client(HttpClient::create(['timeout' => 60])), $key);

// Any other PSR-18 client: pass its PSR-17 request and stream factories too.
$lecto = new LectoClient($psr18Client, $key, $requestFactory, $streamFactory);

// Through RapidAPI
$lecto = LectoClient::rapidApi($psr18Client, $rapidApiKey);
```

The client sends one request per call and does not retry or cache. Wrap the HTTP client for retries
(Symfony's `RetryableHttpClient`), or use translator-bundle, which adds both.

## Errors

| Exception | When |
|---|---|
| `Exception\InvalidRequestException` | Refused before sending (e.g. notes not parallel to texts) |
| `Exception\AuthenticationException` | 401: missing or invalid key |
| `Exception\RateLimitException` | 429; `$e->retryAfter` seconds when Lecto sends Retry-After |
| `Exception\ApiException` | Any other error status; `$e->details` holds Lecto's per-field messages |

All extend `Exception\LectoException`.

## Examples and tests

[`examples/`](examples/) runs against the live API: one string, the v2 options, a large batch, and your own HTTP
client (`LECTO_API_KEY=... php examples/batch.php`). Tests run offline:

```bash
composer install && vendor/bin/phpunit
```

MIT licensed.
