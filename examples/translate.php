<?php

// The shortest path: one string into one language.
//   LECTO_API_KEY=... php translate.php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Survos\Lecto\LectoClient;

$lecto = LectoClient::create(getenv('LECTO_API_KEY') ?: exit("Set LECTO_API_KEY (dashboard.lecto.ai).\n"));

echo $lecto->translateText('The museum opens at nine on Saturdays.', to: 'es', from: 'en'), "\n";
