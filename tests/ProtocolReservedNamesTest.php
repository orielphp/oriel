<?php

declare(strict_types=1);

/**
 * Guards the reserved-name list in docs/advanced/wire-protocol.mdx: a name added to the source
 * without a row on that page fails here, and a row whose name left the source fails too. The
 * source is read for protocol constants and underscore literals; a reserved name written as a
 * bare literal under another shape needs its row added by hand, which is the limit of a scan.
 */
const PROTOCOL_DOC = 'docs/advanced/wire-protocol.mdx';

/** Protocol constants whose value is a name of their own, by constant name. */
const PROTOCOL_CONSTANT_NAMES = '/^(REACTIVE_\w+|\w+_PROP|\w+_HEADER|\w+_SEGMENT|REQUEST_KEY|TOKEN_KEY|CHAIN_KEY|RECORD_KEY)$/';

/** Matching constants that are one component's own prop, never a name every node shares. */
const PROTOCOL_SCOPED_PROPS = [
    'skeleton' => 'Region::SKELETON_PROP, a prop of the region node alone',
    'deferred' => 'Region::DEFERRED_PROP, a prop of the region node alone',
];

/** Underscore literals that are not Oriel's. */
const PROTOCOL_FOREIGN_UNDERSCORE = [
    '_token' => 'Laravel CSRF field',
    '_method' => 'Laravel method spoofing field',
    '_flash' => 'Laravel session flash bookkeeping',
    '_blank' => 'HTML link target',
    '_table_select' => 'a suffix appended to a field name to build an action key',
    '__KEY__' => 'a placeholder swapped out before anything serializes',
    '__invoke' => 'PHP\'s invokable method, named in a route action',
    '_id' => 'a database column suffix the generators read',
];

/**
 * @return list<string>
 */
function protocolDocNames(): array
{
    $markdown = (string) file_get_contents(__DIR__.'/../'.PROTOCOL_DOC);

    preg_match_all('/^\| `([^`]+)` \|/m', $markdown, $matches);

    return $matches[1];
}

/**
 * @return array<string, string> every PHP source file's text, keyed by path
 */
function protocolSources(): array
{
    $sources = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php') {
            $sources[$file->getPathname()] = (string) file_get_contents($file->getPathname());
        }
    }

    return $sources;
}

it('states the count of names it lists', function (): void {
    $markdown = (string) file_get_contents(__DIR__.'/../'.PROTOCOL_DOC);

    preg_match('/The list holds (\d+) names\./', $markdown, $stated);

    expect($stated)->not->toBeEmpty()
        ->and((int) $stated[1])->toBe(count(protocolDocNames()))
        ->and(protocolDocNames())->toBe(array_values(array_unique(protocolDocNames())));
});

it('lists exactly the names the protocol schema declares for the envelope and the node', function (): void {
    $schema = json_decode((string) file_get_contents(ORIEL_PROTOCOL_SCHEMA_PATH), true, flags: JSON_THROW_ON_ERROR);

    $declared = [...array_keys($schema['properties']), ...array_keys($schema['$defs']['node']['properties'])];
    $listed = array_slice(protocolDocNames(), 0, count($declared));

    expect($listed)->toEqualCanonicalizing($declared);
});

it('lists every protocol constant the source declares', function (): void {
    $listed = protocolDocNames();
    $missing = [];
    $found = 0;

    foreach (protocolSources() as $path => $source) {
        preg_match_all("/public const string ([A-Z_]+) = '([^']+)';/", $source, $constants, PREG_SET_ORDER);

        foreach ($constants as [, $name, $value]) {
            if (preg_match(PROTOCOL_CONSTANT_NAMES, $name) !== 1 || array_key_exists($value, PROTOCOL_SCOPED_PROPS)) {
                continue;
            }

            $found++;

            if (! in_array($value, $listed, true)) {
                $missing[] = basename($path).'::'.$name.' = '.$value;
            }
        }
    }

    expect($found)->toBeGreaterThan(15)
        ->and($missing)->toBe([]);
});

it('lists every underscore literal the source writes', function (): void {
    $listed = protocolDocNames();
    $missing = [];
    $found = 0;

    foreach (protocolSources() as $path => $source) {
        preg_match_all("/'(_[A-Za-z_\/]+)'/", $source, $literals);

        foreach (array_unique($literals[1]) as $literal) {
            if (array_key_exists($literal, PROTOCOL_FOREIGN_UNDERSCORE)) {
                continue;
            }

            $found++;

            if (! in_array($literal, $listed, true)) {
                $missing[] = basename($path).': '.$literal;
            }
        }
    }

    expect($found)->toBeGreaterThan(8)
        ->and($missing)->toBe([]);
});

it('lists no name the source and the schema no longer carry', function (): void {
    $haystack = implode("\n", protocolSources()).(string) file_get_contents(ORIEL_PROTOCOL_SCHEMA_PATH);
    $dead = array_values(array_filter(
        protocolDocNames(),
        static fn (string $name): bool => ! str_contains($haystack, "'{$name}'") && ! str_contains($haystack, "\"{$name}\""),
    ));

    expect($dead)->toBe([]);
});

it('keeps the scan honest with a positive control for each shape it reads', function (): void {
    $source = "public const string NEW_PROP = 'newName'; \$row['_newRowKey'] = 1;";

    preg_match_all("/public const string ([A-Z_]+) = '([^']+)';/", $source, $constants, PREG_SET_ORDER);
    preg_match_all("/'(_[A-Za-z_\/]+)'/", $source, $literals);

    expect($constants)->toHaveCount(1)
        ->and(preg_match(PROTOCOL_CONSTANT_NAMES, $constants[0][1]))->toBe(1)
        ->and($literals[1])->toBe(['_newRowKey'])
        ->and(protocolDocNames())->not->toContain('newName')
        ->and(protocolDocNames())->not->toContain('_newRowKey');
});

it('is linked from the overview, which states that the protocol is versioned and not frozen', function (): void {
    $introduction = (string) file_get_contents(docsPath('introduction/overview.mdx'));

    expect($introduction)->toContain('(/advanced/wire-protocol')
        ->and($introduction)->toContain('versioned')
        ->and($introduction)->not->toContain('frozen');
});
