<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

// `extraRecordLinkAttributes()`, v5's bag for the anchor that opens a record. It is table level: one
// bag for every row's anchor, resolved once, so a closure cannot read a record where v5 evaluates
// it per row. A table with no record url has no anchor, so the bag reaches nothing there.

function recordLinkTable(): Table
{
    return Table::make('people')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->recordUrl('/people/{key}');
}

function recordLinkProps(Table $table): array
{
    return json_decode((string) json_encode($table->toNode()['props']), true);
}

it('carries a record link bag on the table and omits it when the author set none', function (): void {
    expect(recordLinkProps(recordLinkTable()))->not->toHaveKey('extraRecordLinkAttributes')
        ->and(recordLinkProps(recordLinkTable()->extraRecordLinkAttributes(['data-testid' => 'open']))['extraRecordLinkAttributes'])
        ->toBe(['data-testid' => 'open']);
});

it('replaces by default, merges on request, and resolves a closure once', function (): void {
    $props = recordLinkProps(
        recordLinkTable()
            ->extraRecordLinkAttributes(['data-a' => '1'])
            ->extraRecordLinkAttributes(['data-b' => '2'])
            ->extraRecordLinkAttributes(fn (): array => ['data-c' => '3'], merge: true),
    );

    expect($props['extraRecordLinkAttributes'])->toBe(['data-b' => '2', 'data-c' => '3']);
});

it('keeps the bag off the rows, which carry only their own reserved keys', function (): void {
    $props = recordLinkProps(recordLinkTable()->extraRecordLinkAttributes(['data-a' => '1']));

    expect(array_keys($props['rows'][0]))->toBe(['_key', 'name', '_url']);
});

it('passes hostile attributes through raw, which is the rule of the channel', function (): void {
    $hostile = ['onclick' => 'alert(1)', 'target' => '_blank', 'rel' => '', 'download' => 'x', 'ping' => 'https://evil.test/'];

    expect(recordLinkProps(recordLinkTable()->extraRecordLinkAttributes($hostile))['extraRecordLinkAttributes'])->toBe($hostile);
});

it('refuses a list where a map was meant', function (): void {
    expect(fn () => recordLinkTable()->extraRecordLinkAttributes(['data-flag']))->toThrow(InvalidArgumentException::class, 'non-empty string');
});

it('refuses a closure that asks for the record, which a table level bag cannot read', function (): void {
    $table = recordLinkTable()->extraRecordLinkAttributes(fn (array $record): array => ['data-id' => $record['_key']]);

    expect(fn () => $table->toNode())->toThrow(InvalidArgumentException::class, 'cannot read a record');
});

it('does not refuse the bag on a table with no record url yet, because a resource applies its default one later', function (): void {
    $bare = Table::make('people')->columns([TextColumn::make('name')])->records([['_key' => '1', 'name' => 'Ada']]);

    $props = recordLinkProps($bare->extraRecordLinkAttributes(['data-a' => '1']));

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
    $props = recordLinkProps(recordLinkTable()->extraRecordLinkAttributes(fn (): array => ['data-a' => '1']));

    expect($props['extraRecordLinkAttributes'])->toBe(['data-a' => '1'])
        ->and($props['rows'][0]['_url'])->toBe('/people/1');
});
