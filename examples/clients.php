<?php

// Pass your own PSR-18 client instead of letting LectoClient::create() find one.

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Survos\Lecto\LectoClient;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

$key = getenv('LECTO_API_KEY') ?: exit("Set LECTO_API_KEY.\n");

// Symfony HttpClient with your own options; Psr18Client is the client and both PSR-17 factories.
$lecto = new LectoClient(new Psr18Client(HttpClient::create(['timeout' => 60])), $key);

printf("%s\n", $lecto->translateText('Good morning', to: 'fr', from: 'en'));

// Detection, languages and account usage.
print_r($lecto->detect('Jó napot kívánok', 'Dobrý den')->detectedLanguages);
$account = $lecto->account();
printf("%d languages; plan %s, %d characters used\n", count($lecto->languages()), $account->plan, $account->usage);
