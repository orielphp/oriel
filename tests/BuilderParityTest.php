<?php

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Envelope;

/**
 * One builder per fixture, keyed by path relative to fixtures/.
 * The coverage guard below fails when a fixture has no entry here.
 *
 * @return array<string, Closure(): (Component|Envelope)>
 */
function fixtureBuilders(): array
{
    return [
        'nodes/badge.json' => fn (): Component => Badge::make('Rendered by @oriel/vue3'),
        'nodes/heading.json' => fn (): Component => Heading::make('Oriel link check')->level(1),
        'pages/basic-page.json' => fn (): Envelope => Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Card::make()
                        ->header([
                            Heading::make('Oriel link check')->level(1),
                        ])
                        ->schema([
                            Text::make('Core (oriel/oriel): dev-main')->key('core-version'),
                            Text::make('Renderer (@oriel/vue3): 0.0.0')->key('renderer-version'),
                            Badge::make('Rendered by @oriel/vue3'),
                        ]),
                ]),
        ),
    ];
}

function builtOutput(Component|Envelope $built): array
{
    return $built instanceof Envelope ? $built->toArray() : $built->toNode();
}

/**
 * ADR-0002 parity is structural equality of parsed JSON: object key order is
 * not significant, but array (children) order, value types, and the JSON
 * object-vs-array distinction are. Decoding to stdClass and sorting object
 * keys recursively makes the canonical re-encodings compare exactly that.
 */
function canonicalize(mixed $value): mixed
{
    if (is_array($value)) {
        return array_map(canonicalize(...), $value);
    }

    if ($value instanceof stdClass) {
        $properties = get_object_vars($value);
        ksort($properties);

        return (object) array_map(canonicalize(...), $properties);
    }

    return $value;
}

function canonicalJson(mixed $decoded): string
{
    return json_encode(
        canonicalize($decoded),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
    );
}

it('reproduces fixture exactly', function (string $relativePath, Closure $builder) {
    $expected = decodeJsonFile(fixturesPath($relativePath));
    $actual = json_decode(json_encode(builtOutput($builder()), JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

    expect(canonicalJson($actual))->toBe(canonicalJson($expected));
})->with('fixture builders');

it('produces output that validates against the protocol schema', function (string $relativePath, Closure $builder) {
    $built = $builder();
    $data = json_decode(json_encode(builtOutput($built), JSON_THROW_ON_ERROR));
    $schemaRef = $built instanceof Envelope
        ? ORIEL_PROTOCOL_SCHEMA_ID
        : ORIEL_PROTOCOL_SCHEMA_ID.'#/$defs/node';

    $result = protocolValidator()->validate($data, $schemaRef);

    expect($result->isValid())->toBeTrue(validationErrors($result));
})->with('fixture builders');

it('has a parity builder for every fixture', function () {
    $missing = array_diff(fixtureFiles(), array_keys(fixtureBuilders()));

    expect($missing)->toBeEmpty(
        'Fixtures without a parity builder: '.implode(', ', $missing),
    );
});

dataset('fixture builders', function (): array {
    $cases = [];

    foreach (fixtureBuilders() as $relativePath => $builder) {
        $cases[$relativePath] = [$relativePath, $builder];
    }

    return $cases;
});
