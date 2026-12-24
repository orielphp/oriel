# Oriel

Oriel is a server driven user interface framework for Laravel. You describe a page's interface in PHP, and Oriel sends that description to the browser as data, where a Vue renderer turns it into a live interface. The layout, the fields, and the actions all live on the server, so you change what the user sees by changing your PHP.

This package, `oriel/oriel`, owns the wire protocol and the schema builders. The Vue renderer that draws them ships separately as [`@orielphp/vue3`](https://github.com/orielphp/vue3).

## Installation

```bash
composer require oriel/oriel

npm install @orielphp/vue3
```

The [installation page](https://oriel.mintlify.site/introduction/installation) lists the requirements and the remaining setup.

## Quick preview

Compose a tree of components and wrap the root in an `Envelope`, which is the payload the browser receives.

```php
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Envelope;

$page = Envelope::make(
    Stack::make()
        ->gap(6)
        ->schema([
            Card::make()
                ->header([
                    Heading::make('Oriel link check')->level(1),
                ])
                ->schema([
                    Text::make('Core (oriel/oriel): dev-main')->key('core-version'),
                    Text::make('Renderer (@orielphp/vue3): x.y.z')->key('renderer-version'),
                    Badge::make('Rendered by @orielphp/vue3'),
                ]),
        ]),
);

$page->toArray(); // ['protocol' => 1, 'schema' => [...]]
$page->toJson();  // {"protocol":1,"schema":{...}}
```

Return `$page` as an Inertia prop from a controller, and render it in Vue with a single `<OrielRenderer :envelope="page" />`.

## Documentation

The full guide lives under [`docs/`](docs/README.md). Start with the [Overview](docs/introduction/overview.mdx) and [Getting started](docs/introduction/getting-started.mdx). The [architecture decision records](docs/adr/README.md) explain why Oriel is built the way it is; the docs explain how to use it.

## Status

Oriel is before its 1.0 release, and the wire protocol is at version 1. Expect the API to still shift as the framework grows. See the [Overview](docs/introduction/overview.mdx) for what pre 1.0 means for stability.

## Testing

Oriel targets PHP 8.5. Run the suite with:

```bash
composer test
```

## License

The MIT License (MIT). See [License File](LICENSE.md) for more information.
