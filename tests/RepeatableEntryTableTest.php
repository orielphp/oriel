<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\RepeatableEntry\TableColumn;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * ADR-0036 amendment 2026-07-29: a repeatable rendered as table ROWS under
 * column headings, which is v5's own answer to repeated label/value pairs and
 * the technique hiddenLabel() per child was standing in for.
 *
 * Verified against v5.7.3 rather than inherited: `table()` takes an explicit
 * array of TableColumn, `TableColumn::make()` requires its label with no
 * fallback to the entry beneath it, and cells pair with columns BY POSITION.
 */

/**
 * @param  array<int, array<string, mixed>>  $items
 * @return array<string, mixed>
 */
function repeatableTableNode(RepeatableEntry $entry, array $items): array
{
    /** @var array<string, mixed> $node */
    $node = Infolist::make()
        ->record(['items' => $items])
        ->schema([$entry])
        ->toNode()['children'][0];

    return $node;
}

function twoColumnRepeatable(): RepeatableEntry
{
    return RepeatableEntry::make('items')
        ->label('Steps')
        ->table([
            TableColumn::make('Step'),
            TableColumn::make('Status'),
        ])
        ->schema([
            TextEntry::make('label'),
            TextEntry::make('state')->placeholder('Not started'),
        ]);
}

it('emits no tableColumns key when table() was never called', function () {
    $node = repeatableTableNode(
        RepeatableEntry::make('items')->schema([TextEntry::make('label')]),
        [['label' => 'Draft the brief']],
    );

    expect($node['props'])->not->toHaveKey('tableColumns');
});

it('emits one heading per column, in declaration order', function () {
    $node = repeatableTableNode(twoColumnRepeatable(), [
        ['label' => 'Draft the brief', 'state' => 'Done'],
    ]);

    expect($node['props']['tableColumns'])->toBe([
        ['label' => 'Step'],
        ['label' => 'Status'],
    ]);
});

it('keeps the per-item stacks exactly as the stacked rendering builds them', function () {
    // table() is a PRESENTATION prop. The rows are the same expanded item
    // schema either way, which is what makes it presentation rather than a
    // second serialization.
    $items = [
        ['label' => 'Draft the brief', 'state' => 'Done'],
        ['label' => 'Review', 'state' => 'In progress'],
    ];

    $withTable = repeatableTableNode(twoColumnRepeatable(), $items);
    $stacked = repeatableTableNode(
        RepeatableEntry::make('items')->label('Steps')->schema([
            TextEntry::make('label'),
            TextEntry::make('state')->placeholder('Not started'),
        ]),
        $items,
    );

    expect($withTable['children'])->toBe($stacked['children']);
});

it('renders a cell whose entry has no state as that entry\'s own empty value', function () {
    // v5's positional pairing has no notion of a "missing key": the item schema
    // is one definition shared by every item, so a row that lacks a value has a
    // cell holding an entry with nothing in it, not a missing cell.
    $node = repeatableTableNode(twoColumnRepeatable(), [
        ['label' => 'Draft the brief', 'state' => 'Done'],
        ['label' => 'Review'],
    ]);

    $second = $node['children'][1]['children'];

    expect($second)->toHaveCount(2)
        ->and($second[1]['props']['value'])->toBeNull()
        ->and($second[1]['props']['placeholder'])->toBe('Not started');
});

it('carries the optional column geometry, and minimises away what is unset', function () {
    $node = repeatableTableNode(
        RepeatableEntry::make('items')
            ->table([
                TableColumn::make('Step')->width('12rem')->wrapHeader(),
                TableColumn::make('Status')->alignment(Alignment::End)->hiddenHeaderLabel(),
            ])
            ->schema([TextEntry::make('label'), TextEntry::make('state')]),
        [['label' => 'Draft', 'state' => 'Done']],
    );

    expect($node['props']['tableColumns'])->toBe([
        ['label' => 'Step', 'width' => '12rem', 'wrapHeader' => true],
        ['label' => 'Status', 'alignment' => 'end', 'hiddenHeaderLabel' => true],
    ]);
});

it('resolves a closure column list and a closure label at serialization', function () {
    $node = repeatableTableNode(
        RepeatableEntry::make('items')
            ->table(fn (): array => [TableColumn::make(fn (): string => 'Resolved')])
            ->schema([TextEntry::make('label')]),
        [['label' => 'Draft']],
    );

    expect($node['props']['tableColumns'])->toBe([['label' => 'Resolved']]);
});

it('renders the placeholder rather than a headed table when the collection is empty', function () {
    $node = repeatableTableNode(
        twoColumnRepeatable()->placeholder('No steps yet'),
        [],
    );

    expect($node)->not->toHaveKey('children')
        ->and($node['props']['placeholder'])->toBe('No steps yet')
        // The headings still ride the wire: the renderer decides what an empty
        // table looks like, and stripping them here would make that impossible.
        ->and($node['props']['tableColumns'])->toHaveCount(2);
});

it('refuses more columns than child entries, where v5 would leave a heading over nothing', function () {
    expect(fn () => repeatableTableNode(
        RepeatableEntry::make('items')
            ->table([TableColumn::make('Step'), TableColumn::make('Status')])
            ->schema([TextEntry::make('label')]),
        [['label' => 'Draft']],
    ))->toThrow(InvalidArgumentException::class, '2 table column(s) for 1 child entry');
});

it('refuses fewer columns than child entries, where v5 SILENTLY DISCARDS the extras', function () {
    expect(fn () => repeatableTableNode(
        RepeatableEntry::make('items')
            ->table([TableColumn::make('Step')])
            ->schema([TextEntry::make('label'), TextEntry::make('state')]),
        [['label' => 'Draft', 'state' => 'Done']],
    ))->toThrow(InvalidArgumentException::class, '1 table column(s) for 2 child entries');
});

it('refuses an empty column list, which reads as a request that produced nothing', function () {
    expect(fn () => repeatableTableNode(
        RepeatableEntry::make('items')->table([])->schema([TextEntry::make('label')]),
        [['label' => 'Draft']],
    ))->toThrow(InvalidArgumentException::class, 'drop the call to keep the stacked rendering');
});

it('refuses something that is not a TableColumn', function () {
    expect(fn () => repeatableTableNode(
        RepeatableEntry::make('items')
            ->table([TextEntry::make('label')])
            ->schema([TextEntry::make('label')]),
        [['label' => 'Draft']],
    ))->toThrow(InvalidArgumentException::class, 'which takes TableColumn instances');
});

it('refuses a column whose label resolves to nothing, since the cells have no other name', function () {
    expect(fn () => repeatableTableNode(
        RepeatableEntry::make('items')
            ->table([TableColumn::make(fn (): string => '')])
            ->schema([TextEntry::make('label')]),
        [['label' => 'Draft']],
    ))->toThrow(InvalidArgumentException::class, 'requires a label');
});

it('refuses an unknown alignment at build time', function () {
    expect(fn () => TableColumn::make('Step')->alignment('sideways'))
        ->toThrow(InvalidArgumentException::class, 'Unknown alignment');
});

it('leaves table() null-safe, so a closure may decline the presentation', function () {
    $node = repeatableTableNode(
        RepeatableEntry::make('items')
            ->table(fn (): ?array => null)
            ->schema([TextEntry::make('label')]),
        [['label' => 'Draft']],
    );

    expect($node['props'])->not->toHaveKey('tableColumns')
        ->and($node['children'])->toHaveCount(1);
});
