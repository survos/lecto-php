<?php

// composer require survos/lecto-php symfony/http-client nyholm/psr7   (or guzzlehttp/guzzle)
// LECTO_API_KEY=... php quickstart.php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Survos\Lecto\LectoClient;

$lecto = LectoClient::create(getenv('LECTO_API_KEY') ?: exit("Set LECTO_API_KEY.\n"));

echo $lecto->translateText('Hello, world!', to: 'es'), "\n";
