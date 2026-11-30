# Examples

Run from the package root after `composer install` (the dev dependencies include Symfony HttpClient):

```bash
export LECTO_API_KEY=your-key        # from the Lecto dashboard
php examples/translate.php           # one string into one language
php examples/batch.php               # v2: context, a note per text, formality, a glossary that keeps names
php examples/large-batch.php         # many texts, split by the Batcher to fit your plan's limits
php examples/clients.php             # your own Symfony HttpClient; detect, languages, account usage
```

Each script is short and self-contained; copy one into your project after
`composer require survos/lecto-php symfony/http-client nyholm/psr7`, and change the autoload path.
