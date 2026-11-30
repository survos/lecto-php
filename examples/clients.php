<?php

// Any PSR-18 client works. LectoClient::create() finds one; or pass yours.

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Survos\Lecto\LectoClient;

$key = getenv('LECTO_API_KEY') ?: exit("Set LECTO_API_KEY.\n");

// Symfony HttpClient: Psr18Client is the client and both PSR-17 factories.
$symfony = new LectoClient(new Symfony\Component\HttpClient\Psr18Client(), $key);

// Guzzle 7: the client, plus its PSR-17 factory for requests and streams.
$factory = new GuzzleHttp\Psr7\HttpFactory();
$guzzle = new LectoClient(new GuzzleHttp\Client(['timeout' => 60]), $key, $factory, $factory);

foreach (['symfony' => $symfony, 'guzzle' => $guzzle] as $name => $client) {
    printf("%-8s %s\n", $name, $client->translateText('Good morning', to: 'fr', from: 'en'));
}

// Detection, languages and account usage.
print_r($symfony->detect('Jó napot kívánok', 'Dobrý den')->detectedLanguages);
printf("%d languages; plan %s, %d characters used\n", count($symfony->languages()), $symfony->account()->plan, $symfony->account()->usage);
