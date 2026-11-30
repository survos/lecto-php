<?php

// Several texts into several languages in one call, with the v2 features:
// batch-wide context, a note per text, a tone, and a glossary that keeps names unchanged.
//   LECTO_API_KEY=... php batch.php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Survos\Lecto\LectoClient;
use Survos\Lecto\Model\Dictionary;
use Survos\Lecto\Model\Formality;
use Survos\Lecto\Model\TranslateRequest;

$lecto = LectoClient::create(getenv('LECTO_API_KEY') ?: exit("Set LECTO_API_KEY (dashboard.lecto.ai).\n"));

$texts = ['Bill Clinton visits the museum', 'Portrait of George Bush', 'Book', 'Add to cart'];

$response = $lecto->translate(new TranslateRequest(
    texts: $texts,
    to: ['es', 'de'],
    from: 'en',
    context: 'A history museum: collection captions and its online shop',
    notes: ['Photograph caption', 'Painting title', 'Shop button: reserve a ticket', 'Shop button'],
    formality: Formality::Less,
    dictionaries: [
        Dictionary::keep('en', 'es', ['Bill Clinton', 'George Bush']),
        Dictionary::keep('en', 'de', ['Bill Clinton', 'George Bush']),
    ],
));

foreach ($response->targets() as $to) {
    foreach ($response->texts($to) as $i => $translation) {
        printf("%-32s %s  %s\n", $texts[$i], $to, $translation);
    }
}
printf("Lecto counted %d characters.\n", $response->translatedCharacters);
