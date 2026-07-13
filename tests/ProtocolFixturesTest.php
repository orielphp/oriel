<?php

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\ValidationResult;
use Opis\JsonSchema\Validator;

const ORIEL_PROTOCOL_SCHEMA_PATH = __DIR__.'/../protocol/oriel-protocol.schema.json';
const ORIEL_PROTOCOL_SCHEMA_ID = 'https://raw.githubusercontent.com/orielphp/oriel/main/protocol/oriel-protocol.schema.json';

function protocolValidator(): Validator
{
    $validator = new Validator;
    $validator->resolver()->registerFile(ORIEL_PROTOCOL_SCHEMA_ID, ORIEL_PROTOCOL_SCHEMA_PATH);

    return $validator;
}

function decodeJsonFile(string $path): mixed
{
    return json_decode(file_get_contents($path), flags: JSON_THROW_ON_ERROR);
}

function validationErrors(ValidationResult $result): string
{
    if ($result->isValid()) {
        return '';
    }

    return json_encode((new ErrorFormatter)->format($result->error()), JSON_PRETTY_PRINT);
}

it('validates page fixture against the protocol envelope', function (string $path) {
    $result = protocolValidator()->validate(decodeJsonFile($path), ORIEL_PROTOCOL_SCHEMA_ID);

    expect($result->isValid())->toBeTrue(validationErrors($result));
})->with('page fixtures');

it('validates node fixture against the node definition', function (string $path) {
    $result = protocolValidator()->validate(decodeJsonFile($path), ORIEL_PROTOCOL_SCHEMA_ID.'#/$defs/node');

    expect($result->isValid())->toBeTrue(validationErrors($result));
})->with('node fixtures');

it('has at least one fixture of each kind', function () {
    expect(glob(__DIR__.'/../fixtures/pages/*.json'))->not->toBeEmpty()
        ->and(glob(__DIR__.'/../fixtures/nodes/*.json'))->not->toBeEmpty();
});

dataset('page fixtures', function (): array {
    $paths = glob(__DIR__.'/../fixtures/pages/*.json');

    return array_combine(array_map(basename(...), $paths), $paths);
});

dataset('node fixtures', function (): array {
    $paths = glob(__DIR__.'/../fixtures/nodes/*.json');

    return array_combine(array_map(basename(...), $paths), $paths);
});
