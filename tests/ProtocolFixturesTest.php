<?php

declare(strict_types=1);

it('validates page fixture against the protocol envelope', function (string $path) {
    $result = protocolValidator()->validate(decodeJsonFile($path), ORIEL_PROTOCOL_SCHEMA_ID);

    expect($result->isValid())->toBeTrue(validationErrors($result));
})->with('page fixtures');

it('validates node fixture against the node definition', function (string $path) {
    $result = protocolValidator()->validate(decodeJsonFile($path), ORIEL_PROTOCOL_SCHEMA_ID.'#/$defs/node');

    expect($result->isValid())->toBeTrue(validationErrors($result));
})->with('node fixtures');

it('has at least one fixture of each kind', function () {
    expect(fixturesOfKind('pages'))->not->toBeEmpty()
        ->and(fixturesOfKind('nodes'))->not->toBeEmpty();
});

it('keeps every fixture under nodes/ or pages/', function () {
    $unknown = array_diff(fixtureFiles(), fixturesOfKind('nodes'), fixturesOfKind('pages'));

    expect($unknown)->toBeEmpty(
        'Fixtures outside the validated nodes/ and pages/ directories: '.implode(', ', $unknown),
    );
});

/**
 * @return list<string>
 */
function fixturesOfKind(string $kind): array
{
    return array_values(array_filter(
        fixtureFiles(),
        fn (string $path): bool => str_starts_with($path, $kind.'/'),
    ));
}

dataset('page fixtures', function (): array {
    $paths = fixturesOfKind('pages');

    return array_combine($paths, array_map(fixturesPath(...), $paths));
});

dataset('node fixtures', function (): array {
    $paths = fixturesOfKind('nodes');

    return array_combine($paths, array_map(fixturesPath(...), $paths));
});
