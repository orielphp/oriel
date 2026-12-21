<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

// `extraRecordLinkAttributes()`, v5's bag for the anchor that opens a record. An array or a closure
// that reads no record is table level: one bag, resolved once. A closure that asks for the record
// resolves per row, as v5 evaluates it, and rides that row under `_linkAttributes`. A table with no
// record url has no anchor, so the bag reaches nothing there.

function recordLinkTable(): Table
{
    return Table::make('people')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->recordUrl('/people/{key}');
}

it('carries a record link bag on the table and omits it when the author set none', function (): void {
    expect(jsonTableProps(recordLinkTable()))->not->toHaveKey('extraRecordLinkAttributes')
        ->and(jsonTableProps(recordLinkTable()->extraRecordLinkAttributes(['data-testid' => 'open']))['extraRecordLinkAttributes'])
        ->toBe(['data-testid' => 'open']);
});

it('replaces by default, merges on request, and resolves a closure once', function (): void {
    $props = jsonTableProps(
        recordLinkTable()
            ->extraRecordLinkAttributes(['data-a' => '1'])
            ->extraRecordLinkAttributes(['data-b' => '2'])
            ->extraRecordLinkAttributes(fn (): array => ['data-c' => '3'], merge: true),
    );

    expect($props['extraRecordLinkAttributes'])->toBe(['data-b' => '2', 'data-c' => '3']);
});

it('keeps the bag off the rows, which carry only their own reserved keys', function (): void {
    $props = jsonTableProps(recordLinkTable()->extraRecordLinkAttributes(['data-a' => '1']));

    expect(array_keys($props['rows'][0]))->toBe(['_key', 'name', '_url']);
});

it('passes hostile attributes through raw, which is the rule of the channel', function (): void {
    $hostile = ['onclick' => 'alert(1)', 'target' => '_blank', 'rel' => '', 'download' => 'x', 'ping' => 'https://evil.test/'];

    expect(jsonTableProps(recordLinkTable()->extraRecordLinkAttributes($hostile))['extraRecordLinkAttributes'])->toBe($hostile);
});

it('refuses a list where a map was meant', function (): void {
    expect(fn () => recordLinkTable()->extraRecordLinkAttributes(['data-flag']))->toThrow(InvalidArgumentException::class, 'non-empty string');
});

it('resolves a closure that asks for the record once per row, and carries nothing on the table', function (): void {
    $table = Table::make('people')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada'], ['_key' => '2', 'name' => 'Grace']])
        ->recordUrl('/people/{key}')
        ->extraRecordLinkAttributes(fn (array $record): array => ['data-id' => $record['_key'], 'aria-label' => 'Open '.$record['name']]);

    $props = jsonTableProps($table);

    expect($props)->not->toHaveKey('extraRecordLinkAttributes')
        ->and($props['rows'][0]['_linkAttributes'])->toBe(['data-id' => '1', 'aria-label' => 'Open Ada'])
        ->and($props['rows'][1]['_linkAttributes'])->toBe(['data-id' => '2', 'aria-label' => 'Open Grace']);
});

it('folds a literal layer and a record reading layer per row, in declaration order', function (): void {
    $props = jsonTableProps(
        recordLinkTable()
            ->extraRecordLinkAttributes(['data-a' => 'literal', 'data-b' => 'literal'])
            ->extraRecordLinkAttributes(fn (array $record): array => ['data-b' => 'row '.$record['_key']], merge: true),
    );

    expect($props)->not->toHaveKey('extraRecordLinkAttributes')
        ->and($props['rows'][0]['_linkAttributes'])->toBe(['data-a' => 'literal', 'data-b' => 'row 1']);
});

it('sends the per row bag only on a row that draws an anchor, and never when nothing reads the record', function (): void {
    $bare = Table::make('people')->columns([TextColumn::make('name')])->records([['_key' => '1', 'name' => 'Ada']])
        ->extraRecordLinkAttributes(fn (array $record): array => ['data-id' => $record['_key']]);

    expect(array_keys(jsonTableProps($bare)['rows'][0]))->toBe(['_key', 'name'])
        ->and(array_keys(jsonTableProps(recordLinkTable()->extraRecordLinkAttributes(fn (): array => ['data-a' => '1']))['rows'][0]))->toBe(['_key', 'name', '_url']);
});

it('runs the belt and refuses an href on the per row result too', function (): void {
    expect(fn () => jsonTableProps(recordLinkTable()->extraRecordLinkAttributes(fn (array $record): array => ['href' => '/x'.$record['_key']])))
        ->toThrow(InvalidArgumentException::class, 'cannot carry an href')
        ->and(fn () => jsonTableProps(recordLinkTable()->extraRecordLinkAttributes(fn (array $record): array => ['a b' => '1'])))
        ->toThrow(InvalidArgumentException::class, 'cannot be an HTML attribute name');

    $hostile = ['onclick' => 'alert(1)', 'target' => '_blank'];

    expect(jsonTableProps(recordLinkTable()->extraRecordLinkAttributes(fn (array $record): array => $hostile))['rows'][0]['_linkAttributes'])->toBe($hostile);
});

it('reserves the row key, so a column cannot take it', function (): void {
    expect(Table::RESERVED_ROW_KEYS)->toContain('_linkAttributes')
        ->and(fn () => TextColumn::make('_linkAttributes'))->toThrow(InvalidArgumentException::class, 'one of the names a table row carries for itself');
});

it('does not refuse the bag on a table with no record url yet, because a resource applies its default one later', function (): void {
    $bare = Table::make('people')->columns([TextColumn::make('name')])->records([['_key' => '1', 'name' => 'Ada']]);

    $props = jsonTableProps($bare->extraRecordLinkAttributes(['data-a' => '1']));

    // The bag travels and no row carries a url, so the renderer draws no anchor for it to reach.
    expect($props['extraRecordLinkAttributes'])->toBe(['data-a' => '1'])
        ->and(array_keys($props['rows'][0]))->toBe(['_key', 'name']);
});

it('refuses an href, which would send a new tab somewhere the row click does not go', function (): void {
    $message = 'cannot carry an href: the record link\'s address is recordUrl()';

    expect(fn () => recordLinkTable()->extraRecordLinkAttributes(['href' => '/elsewhere']))
        ->toThrow(InvalidArgumentException::class, $message)
        ->and(fn () => recordLinkTable()->extraRecordLinkAttributes(['data-a' => '1'])->extraRecordLinkAttributes(['HREF' => '/x'], merge: true))
        ->toThrow(InvalidArgumentException::class, $message)
        ->and(fn () => recordLinkTable()->extraRecordLinkAttributes(fn (): array => ['href' => '/x'])->toNode())
        ->toThrow(InvalidArgumentException::class, $message);

    // The positive control: the same call without the key builds, and the record url is untouched.
    $props = jsonTableProps(recordLinkTable()->extraRecordLinkAttributes(fn (): array => ['data-a' => '1']));

    expect($props['extraRecordLinkAttributes'])->toBe(['data-a' => '1'])
        ->and($props['rows'][0]['_url'])->toBe('/people/1');
});
