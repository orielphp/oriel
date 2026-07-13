<?php

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\ValidationResult;
use Opis\JsonSchema\Validator;
use Oriel\Oriel\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

const ORIEL_PROTOCOL_SCHEMA_PATH = __DIR__.'/../protocol/oriel-protocol.schema.json';
const ORIEL_PROTOCOL_SCHEMA_ID = 'https://raw.githubusercontent.com/orielphp/oriel/main/protocol/oriel-protocol.schema.json';

function protocolValidator(): Validator
{
    $validator = new Validator;
    $validator->resolver()->registerFile(ORIEL_PROTOCOL_SCHEMA_ID, ORIEL_PROTOCOL_SCHEMA_PATH);

    return $validator;
}

function fixturesPath(string $relative = ''): string
{
    $base = __DIR__.'/../fixtures';

    return $relative === '' ? $base : $base.'/'.$relative;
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
