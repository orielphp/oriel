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

/**
 * Every fixture file under fixtures/, recursively, as paths relative to
 * fixtures/ (e.g. "nodes/badge.json").
 *
 * @return list<string>
 */
function fixtureFiles(): array
{
    $files = new RegexIterator(
        new RecursiveIteratorIterator(new RecursiveDirectoryIterator(fixturesPath(), FilesystemIterator::SKIP_DOTS)),
        '/\.json$/',
    );

    $relative = array_map(
        static fn (SplFileInfo $file): string => substr($file->getPathname(), strlen(fixturesPath()) + 1),
        iterator_to_array($files, preserve_keys: false),
    );

    sort($relative);

    return $relative;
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
