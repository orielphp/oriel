<?php

it('validates page fixture against the protocol envelope', function (string $path) {
    $result = protocolValidator()->validate(decodeJsonFile($path), ORIEL_PROTOCOL_SCHEMA_ID);

    expect($result->isValid())->toBeTrue(validationErrors($result));
})->with('page fixtures');

it('validates node fixture against the node definition', function (string $path) {
    $result = protocolValidator()->validate(decodeJsonFile($path), ORIEL_PROTOCOL_SCHEMA_ID.'#/$defs/node');

    expect($result->isValid())->toBeTrue(validationErrors($result));
})->with('node fixtures');

it('has at least one fixture of each kind', function () {
    expect(glob(fixturesPath('pages/*.json')))->not->toBeEmpty()
        ->and(glob(fixturesPath('nodes/*.json')))->not->toBeEmpty();
});

dataset('page fixtures', function (): array {
    $paths = glob(fixturesPath('pages/*.json'));

    return array_combine(array_map(basename(...), $paths), $paths);
});

dataset('node fixtures', function (): array {
    $paths = glob(fixturesPath('nodes/*.json'));

    return array_combine(array_map(basename(...), $paths), $paths);
});
