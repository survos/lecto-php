<?php

// Hundreds of texts: the Batcher splits them to fit your plan's per-request limits
// (characters and target languages per request) and returns everything merged, in order.
//   LECTO_API_KEY=... php large-batch.php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Survos\Lecto\Batcher;
use Survos\Lecto\LectoClient;
use Survos\Lecto\Model\TranslateRequest;
use Survos\Lecto\Plan;

$lecto = LectoClient::create(getenv('LECTO_API_KEY') ?: exit("Set LECTO_API_KEY (dashboard.lecto.ai).\n"));

$objects = ['ceramic', 'bronze', 'woven', 'carved wooden', 'painted', 'gilded'];
$things = ['bowl', 'mask', 'figurine', 'vessel', 'textile fragment', 'ceremonial knife'];
$titles = [];
foreach ($objects as $o) {
    foreach ($things as $t) {
        $titles[] = ucfirst("$o $t from the collection, with its original label");
    }
}

$response = (new Batcher($lecto, Plan::PayAsYouGo))->translate(new TranslateRequest(
    texts: $titles,
    to: ['es', 'fr', 'de'],
    from: 'en',
    context: 'Object titles in a museum catalogue',
));

printf("%d titles into %d languages in %d requests (%d characters)\n",
    count($titles), count($response->targets()), $response->requests, $response->translatedCharacters);
printf("first: %s\n", $response->texts('fr')[0]);
printf("last:  %s\n", $response->texts('fr')[count($titles) - 1]);
