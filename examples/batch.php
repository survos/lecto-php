<?php

// Many texts into several languages, with context, per-text notes, a tone, and names kept as they are.
// The Batcher packs the texts into as few requests as your plan allows and returns them merged, in order.

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Survos\Lecto\Batcher;
use Survos\Lecto\LectoClient;
use Survos\Lecto\Model\Dictionary;
use Survos\Lecto\Model\Formality;
use Survos\Lecto\Model\TranslateRequest;
use Survos\Lecto\Plan;

$lecto = LectoClient::create(getenv('LECTO_API_KEY') ?: exit("Set LECTO_API_KEY.\n"));

$titles = [
    'Bill Clinton visits the museum',
    'Portrait of George Bush',
    'Checkout',
    'Add to cart',
];

$response = (new Batcher($lecto, Plan::Sandbox))->translate(new TranslateRequest(
    texts: $titles,
    to: ['es', 'de'],
    from: 'en',
    context: 'Museum collection catalogue and shop',
    notes: ['Photograph caption', 'Painting title', 'Shop button', 'Shop button'],
    formality: Formality::Less,
    dictionaries: [
        Dictionary::keep('en', 'es', ['Bill Clinton', 'George Bush']),
        Dictionary::keep('en', 'de', ['Bill Clinton', 'George Bush']),
    ],
));

foreach ($response->targets() as $to) {
    foreach ($response->texts($to) as $i => $text) {
        printf("%-34s %s: %s\n", $titles[$i], $to, $text);
    }
}
printf("%d characters in %d request(s)\n", $response->translatedCharacters, $response->requests);
