<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\Layout\Stack as LayoutStack;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\Alignment;

// v5's ColumnGroup: a heading over a run of columns. The leaf `columns` list is unchanged, so every
// capability reading leaves keeps working, and the groups ride beside it in `columnGroups`, naming
// their members by key. What is drawn is the renderer's one on-screen derivation.

function columnGroupTable(array $columns): Table
{
    return Table::make('orders')
        ->columns($columns)
        ->records([['_key' => '1', 'name' => 'Ada', 'net' => 10, 'tax' => 2, 'city' => 'London']]);
}

function columnGroupProps(Table $table): array
{
    return json_decode((string) json_encode($table->toNode()['props']), true);
}

it('keeps the leaf column list flat and puts each group beside it, naming its members', function (): void {
    $props = columnGroupProps(columnGroupTable([
        TextColumn::make('name')->label('Name'),
        ColumnGroup::make('Amounts', [
            TextColumn::make('net')->label('Net')->sortable(),
            TextColumn::make('tax')->label('Tax'),
        ]),
        ColumnGroup::make('Place', [TextColumn::make('city')->label('City')]),
    ])->records(onePage([['_key' => '1', 'name' => 'Ada', 'net' => 10, 'tax' => 2, 'city' => 'London']])));

    expect(array_column($props['columns'], 'key'))->toBe(['name', 'net', 'tax', 'city'])
        ->and($props['columns'][1])->toBe(['key' => 'net', 'label' => 'Net', 'sortable' => true])
        ->and($props['columnGroups'])->toBe([
            ['label' => 'Amounts', 'columns' => ['net', 'tax']],
            ['label' => 'Place', 'columns' => ['city']],
        ]);
});

it('omits columnGroups on a table that declares none', function (): void {
    expect(columnGroupProps(columnGroupTable([TextColumn::make('name')])))->not->toHaveKey('columnGroups');
});

it('carries alignment, wrapHeader and the responsive pair, each omitted at its default', function (): void {
    $group = ColumnGroup::make('Amounts', [TextColumn::make('net')])
        ->alignCenter()
        ->wrapHeader()
        ->hiddenFrom('xl')
        ->visibleFrom('sm');

    expect($group->toArray())->toBe([
        'label' => 'Amounts',
        'columns' => ['net'],
        'align' => 'center',
        'wrapHeader' => true,
        'hiddenFrom' => 'xl',
        'visibleFrom' => 'sm',
    ])
        ->and(ColumnGroup::make('A', [TextColumn::make('net')])->alignment(Alignment::Start)->wrapHeader(false)->toArray())
        ->toBe(['label' => 'A', 'columns' => ['net']])
        ->and(ColumnGroup::make('A', [TextColumn::make('net')])->alignment('end')->toArray()['align'])->toBe('end');
});

it('refuses an alignment outside the vocabulary and a breakpoint that hides nothing', function (): void {
    expect(fn () => ColumnGroup::make('A')->alignment('middle'))->toThrow(InvalidArgumentException::class, 'The alignment must be one of')
        ->and(fn () => ColumnGroup::make('A')->hiddenFrom('tablet'))->toThrow(InvalidArgumentException::class, 'hiddenFrom() takes one of');
});

it('passes the header attribute bag through raw, an event handler included', function (): void {
    $group = ColumnGroup::make('Amounts', [TextColumn::make('net')])
        ->extraHeaderAttributes(['data-testid' => 'amounts', 'onclick' => 'alert(1)'])
        ->extraHeaderAttributes(fn (ColumnGroup $group): array => ['data-label' => $group->getLabel()], merge: true);

    expect((array) $group->toArray()['extraHeaderAttributes'])->toBe([
        'data-testid' => 'amounts',
        'onclick' => 'alert(1)',
        'data-label' => 'Amounts',
    ])
        ->and(ColumnGroup::make('A', [TextColumn::make('net')])->toArray())->not->toHaveKey('extraHeaderAttributes')
        ->and(fn () => ColumnGroup::make('A')->extraHeaderAttributes(['data-flag']))->toThrow(InvalidArgumentException::class, 'non-empty string');
});

it('resolves a closure label and columns, and translates the label on request', function (): void {
    app('translator')->addLines(['*.Amounts' => 'Beträge'], 'de');
    app()->setLocale('de');

    $group = ColumnGroup::make(fn (): string => 'Amounts', fn (): array => [TextColumn::make('net')]);

    expect($group->toArray())->toBe(['label' => 'Amounts', 'columns' => ['net']])
        ->and($group->translateLabel()->getLabel())->toBe('Beträge')
        ->and(fn () => ColumnGroup::make(fn (): int => 1, [TextColumn::make('net')])->getLabel())->toThrow(InvalidArgumentException::class, 'resolves to a string');

    app()->setLocale('en');
});

it('links each member back to its group, as v5 does', function (): void {
    $net = TextColumn::make('net');
    $group = ColumnGroup::make('Amounts', [$net]);
    columnGroupTable([$group]);

    expect($net->getGroup())->toBe($group)
        ->and(TextColumn::make('name')->getGroup())->toBeNull();
});

it('names only the members this request serializes, and drops a group the author emptied', function (): void {
    $props = columnGroupProps(columnGroupTable([
        TextColumn::make('name'),
        ColumnGroup::make('Amounts', [TextColumn::make('net'), TextColumn::make('tax')->hidden()]),
        ColumnGroup::make('Place', [TextColumn::make('city')->visible(false)]),
    ]));

    expect(array_column($props['columns'], 'key'))->toBe(['name', 'net'])
        ->and($props['columnGroups'])->toBe([['label' => 'Amounts', 'columns' => ['net']]]);

    $none = columnGroupProps(columnGroupTable([
        TextColumn::make('name'),
        ColumnGroup::make('Place', [TextColumn::make('city')->hidden()]),
    ]));

    expect($none)->not->toHaveKey('columnGroups');
});

it('reads members through every leaf capability: sort whitelist, summaries and the duplicate key guard', function (): void {
    $props = columnGroupProps(columnGroupTable([
        TextColumn::make('name'),
        ColumnGroup::make('Amounts', [TextColumn::make('net')->sortable()->summarize(Sum::make())]),
    ])->defaultSort('net'));

    // A records() array sends no sort (ADR-0011 amendment, round 27), so the whitelist is read on a closure source.
    $sorted = columnGroupProps(columnGroupTable([
        TextColumn::make('name'),
        ColumnGroup::make('Amounts', [TextColumn::make('net')->sortable()]),
    ])->defaultSort('net')->records(onePage([['_key' => '1', 'name' => 'Ada', 'net' => 4]])));

    expect($sorted['sort'])->toMatchArray(['column' => 'net'])
        ->and($props['summaries'][0]['values'])->toHaveKey('net')
        ->and(fn () => columnGroupTable([
            TextColumn::make('net'),
            ColumnGroup::make('Amounts', [TextColumn::make('net')]),
        ]))->toThrow(InvalidArgumentException::class, 'declared twice');
});

it('refuses a group beside layout columns, in either order', function (array $columns): void {
    expect(fn () => columnGroupTable($columns)->toNode())
        ->toThrow(InvalidArgumentException::class, 'a layout table has no header row');
})->with([
    'group first' => [[ColumnGroup::make('Amounts', [TextColumn::make('net')]), LayoutStack::make([TextColumn::make('name')])]],
    'layout first' => [[LayoutStack::make([TextColumn::make('name')]), ColumnGroup::make('Amounts', [TextColumn::make('net')])]],
]);

it('refuses a layout container inside a group', function (): void {
    expect(fn () => columnGroupTable([ColumnGroup::make('Amounts', [LayoutStack::make([TextColumn::make('net')])])]))
        ->toThrow(InvalidArgumentException::class, 'A layout container cannot sit in a group');
});

it('refuses a group that heads nothing', function (): void {
    expect(fn () => columnGroupTable([TextColumn::make('name'), ColumnGroup::make('Amounts')]))
        ->toThrow(InvalidArgumentException::class, 'declares no columns');
});

it('refuses a group whose members are partly fixed, since the fixed block would split it', function (): void {
    expect(fn () => columnGroupTable([
        TextColumn::make('name'),
        ColumnGroup::make('Amounts', [TextColumn::make('net')->fixed(), TextColumn::make('tax')]),
    ])->reorderableColumns()->toNode())->toThrow(InvalidArgumentException::class, 'every member fixed() or none');

    $props = columnGroupProps(columnGroupTable([
        ColumnGroup::make('Amounts', [TextColumn::make('net')->fixed(), TextColumn::make('tax')->fixed()]),
        TextColumn::make('name'),
    ])->reorderableColumns());

    expect($props['reorderableColumns'])->toBeTrue()
        ->and($props['columnGroups'][0]['columns'])->toBe(['net', 'tax']);
});

it('refuses a column handed a group it was not declared inside', function (): void {
    expect(fn () => columnGroupTable([TextColumn::make('net')->group(ColumnGroup::make('Amounts'))]))
        ->toThrow(InvalidArgumentException::class, 'is not declared inside it');
});

it('lets a group be partly fixed where fixed() is inert: a table that does not reorder, or a member the author hid', function (): void {
    $plain = columnGroupProps(columnGroupTable([
        ColumnGroup::make('Amounts', [TextColumn::make('net')->fixed(), TextColumn::make('tax')]),
    ]));

    $hidden = columnGroupProps(columnGroupTable([
        ColumnGroup::make('Amounts', [TextColumn::make('net')->fixed(), TextColumn::make('tax')->hidden()]),
    ])->reorderableColumns());

    expect($plain['columnGroups'][0]['columns'])->toBe(['net', 'tax'])
        ->and($hidden['columnGroups'][0]['columns'])->toBe(['net']);
});

it('refuses a member already headed by another group', function (): void {
    expect(fn () => columnGroupTable([ColumnGroup::make('Amounts', [TextColumn::make('net')->group(ColumnGroup::make('Other'))])]))
        ->toThrow(InvalidArgumentException::class, 'already belongs to the group "Other"');
});
