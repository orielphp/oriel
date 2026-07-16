<?php

declare(strict_types=1);

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\ValidationResult;
use Opis\JsonSchema\Validator;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Envelope;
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

function docsPath(string $relative = ''): string
{
    $base = __DIR__.'/../docs';

    return $relative === '' ? $base : $base.'/'.$relative;
}

/**
 * Every user documentation page as a path relative to docs/, excluding the
 * normative adr/ tree and the index itself.
 *
 * @return list<string>
 */
function docPages(): array
{
    $files = new RegexIterator(
        new RecursiveIteratorIterator(new RecursiveDirectoryIterator(docsPath(), FilesystemIterator::SKIP_DOTS)),
        '/\.md$/',
    );

    $pages = [];

    foreach ($files as $file) {
        $relative = str_replace(docsPath().'/', '', $file->getPathname());

        if (str_starts_with($relative, 'adr/') || $relative === 'README.md') {
            continue;
        }

        $pages[] = $relative;
    }

    sort($pages);

    return $pages;
}

function validationErrors(ValidationResult $result): string
{
    if ($result->isValid()) {
        return '';
    }

    return json_encode((new ErrorFormatter)->format($result->error()), JSON_PRETTY_PRINT);
}

/**
 * @return array<string, mixed>
 */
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
