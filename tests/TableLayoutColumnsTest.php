<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\Layout\Grid;
use Oriel\Oriel\Schema\Columns\Layout\Panel;
use Oriel\Oriel\Schema\Columns\Layout\Split;
use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The refusals get the most coverage here on purpose. A container's whole design is that
 * certain combinations cannot be expressed, and an unguarded refusal is indistinguishable from
 * a feature that silently does nothing, which is v5's behaviour in two places.
 */
function inboxRows(): array
{
    return [
        ['_key' => '1', 'title' => 'Backup finished', 'body' => 'All volumes.', 'when' => '2h'],
        ['_key' => '2', 'title' => 'Deploy failed', 'body' => 'Rolled back.', 'when' => '1d'],
    ];
}

function layoutTable(array $columns): Table
{
    return Table::make('inbox')->columns($columns)->records(inboxRows());
}

it('emits a container as a typed node with children, and flags the table', function () {
    $props = layoutTable([
        Split::make([
            TextColumn::make('title')->label('Title'),
            TextColumn::make('when')->label('When'),
        ]),
    ])->toNode()['props'];

    expect($props['columnsLayout'])->toBeTrue()
        ->and($props['columns'])->toHaveCount(1)
        ->and($props['columns'][0])->toBe([
            'type' => 'split',
            'children' => [
                ['key' => 'title', 'label' => 'Title'],
                ['key' => 'when', 'label' => 'When'],
            ],
        ]);
});

it('omits columnsLayout entirely for an ordinary headed table', function () {
    $props = Table::make('plain')
        ->columns([TextColumn::make('title')])
        ->records(inboxRows())
        ->toNode()['props'];

    expect($props)->not->toHaveKey('columnsLayout');
});

it('minimises every container prop at its default', function () {
    $split = Split::make([TextColumn::make('title')])->toArray();
    $stack = Stack::make([TextColumn::make('title')])->toArray();
    $panel = Panel::make([TextColumn::make('title')])->toArray();

    // No from, no align, no space, no collapsible, no grow: a bare container is
    // its type and its children and nothing else.
    expect(array_keys($split))->toBe(['type', 'children'])
        ->and(array_keys($stack))->toBe(['type', 'children'])
        ->and(array_keys($panel))->toBe(['type', 'children']);
});

it('carries the split breakpoint and drops the one that means everywhere', function () {
    expect(Split::make([TextColumn::make('a')])->from('md')->toArray())->toHaveKey('from', 'md')
        ->and(Split::make([TextColumn::make('a')])->from('default')->toArray())->not->toHaveKey('from');
});

it('bounds the split breakpoint to the ADR-0028 vocabulary', function () {
    expect(fn () => Split::make([TextColumn::make('a')])->from('tablet'))
        ->toThrow(InvalidArgumentException::class, 'Unknown from breakpoint "tablet"');
});

it('maps the three stack space tiers and refuses a fourth', function () {
    foreach ([1, 2, 3] as $tier) {
        expect(Stack::make([TextColumn::make('a')])->space($tier)->toArray())->toHaveKey('space', $tier);
    }

    expect(fn () => Stack::make([TextColumn::make('a')])->space(4))
        ->toThrow(InvalidArgumentException::class, 'Unknown stack space "4"');
});

it('omits the stack default alignment and folds the writing-direction aliases', function () {
    expect(Stack::make([TextColumn::make('a')])->alignStart()->toArray())->not->toHaveKey('align')
        ->and(Stack::make([TextColumn::make('a')])->alignEnd()->toArray())->toHaveKey('align', 'end')
        ->and(Stack::make([TextColumn::make('a')])->alignment('right')->toArray())->toHaveKey('align', 'end')
        ->and(Stack::make([TextColumn::make('a')])->alignment('left')->toArray())->not->toHaveKey('align');
});

it('normalises the layout grid tracks through the shared grid vocabulary', function () {
    expect(Grid::make(['default' => 1, 'md' => 2])->schema([TextColumn::make('a')])->toArray())
        ->toHaveKey('columns', ['md' => 2])
        ->and(Grid::make(3)->schema([TextColumn::make('a')])->toArray())
        ->toHaveKey('columns', 3);
});

it('emits grow only when a child opts out, on containers and columns alike', function () {
    $split = Split::make([
        TextColumn::make('title'),
        TextColumn::make('when')->grow(false),
        Stack::make([TextColumn::make('body')])->grow(false),
    ])->toArray();

    expect($split['children'][0])->not->toHaveKey('grow')
        ->and($split['children'][1])->toHaveKey('grow', false)
        ->and($split['children'][2])->toHaveKey('grow', false);
});

it('implies collapsible from collapsed, as v5 does', function () {
    $panel = Panel::make([TextColumn::make('a')])->collapsed()->toArray();

    expect($panel)->toHaveKey('collapsible', true)->toHaveKey('collapsed', true);

    $collapsible = Panel::make([TextColumn::make('a')])->collapsible()->toArray();

    expect($collapsible)->toHaveKey('collapsible', true)->not->toHaveKey('collapsed');
});

it('nests containers arbitrarily and keeps document order through the tree', function () {
    $table = layoutTable([
        Split::make([
            ImageColumn::make('avatar')->alt('Avatar'),
            Stack::make([
                TextColumn::make('title'),
                Panel::make([
                    Grid::make(2)->schema([
                        TextColumn::make('body'),
                        TextColumn::make('when'),
                    ]),
                ]),
            ]),
        ]),
    ]);

    // The row shape is the flattened child list in document order, four levels deep: children are
    // the unit.
    $row = $table->toNode()['props']['rows'][0];

    expect(array_keys($row))->toBe(['_key', 'avatar', 'title', 'body', 'when']);
});

it('mixes plain columns and containers in one declaration', function () {
    $props = layoutTable([
        TextColumn::make('title')->label('Title'),
        Split::make([TextColumn::make('body'), TextColumn::make('when')]),
    ])->toNode()['props'];

    expect($props['columnsLayout'])->toBeTrue()
        ->and($props['columns'][0])->toBe(['key' => 'title', 'label' => 'Title'])
        ->and($props['columns'][1]['type'])->toBe('split');
});

it('refuses an empty container rather than rendering nothing', function () {
    expect(fn () => Split::make([]))
        ->toThrow(InvalidArgumentException::class, 'A split container needs at least one child');
});

it('refuses a child that is neither a column nor a container', function () {
    expect(fn () => Stack::make(['not a column']))
        ->toThrow(InvalidArgumentException::class, 'A stack container takes columns and other containers; got string');
});

it('refuses a summarizer anywhere in a layout table', function () {
    expect(fn () => layoutTable([
        TextColumn::make('title'),
        Split::make([
            TextColumn::make('body'),
            TextColumn::make('when')->summarize(Sum::make()),
        ]),
    ]))->toThrow(InvalidArgumentException::class, 'a summary row aligns values under columns');
});

it('refuses a toggleable column inside a layout table', function () {
    expect(fn () => layoutTable([
        Split::make([TextColumn::make('title'), TextColumn::make('when')->toggleable()]),
    ]))->toThrow(InvalidArgumentException::class, 'initialises no column manager');
});

it('refuses a fixed column inside a layout table', function () {
    expect(fn () => layoutTable([
        Split::make([TextColumn::make('title')->fixed(), TextColumn::make('when')]),
    ]))->toThrow(InvalidArgumentException::class, 'offers no reordering');
});

it('refuses a row header or a sticky column inside a layout table', function (TextColumn $column) {
    expect(fn () => layoutTable([Split::make([$column, TextColumn::make('when')])]))
        ->toThrow(InvalidArgumentException::class, 'draws no table cell to head a row');
})->with([
    'rowHeader()' => [fn (): TextColumn => TextColumn::make('title')->rowHeader()],
    'sticky()' => [fn (): TextColumn => TextColumn::make('title')->sticky()],
]);

it('refuses reorderableColumns alongside layout columns, at serialization', function () {
    // Order-independent: reorderableColumns() may be called after columns(), so
    // the refusal cannot live in columns() alone.
    $table = layoutTable([Split::make([TextColumn::make('title')])])->reorderableColumns();

    expect(fn () => $table->toNode())
        ->toThrow(InvalidArgumentException::class, 'no header grip to drag');
});

it('refuses a second collapsible container where v5 silently keeps the last', function () {
    expect(fn () => layoutTable([
        Panel::make([TextColumn::make('title')])->collapsible(),
        Panel::make([TextColumn::make('when')])->collapsible(),
    ]))->toThrow(InvalidArgumentException::class, 'A table supports one collapsible layout container; 2 were declared');
});

it('finds a collapsible container nested inside another container', function () {
    expect(fn () => layoutTable([
        Split::make([
            TextColumn::make('title'),
            Panel::make([TextColumn::make('body')])->collapsible(),
        ]),
        Panel::make([TextColumn::make('when')])->collapsible(),
    ]))->toThrow(InvalidArgumentException::class, '2 were declared');
});

it('catches a column mutated into an illegal state after columns() was called', function () {
    // The construction guard runs in columns(), but a column is an object the
    // author may still hold. The serialization re-check is what closes this.
    $late = TextColumn::make('when');
    $table = layoutTable([Split::make([TextColumn::make('title'), $late])]);

    $late->toggleable();

    expect(fn () => $table->toNode())
        ->toThrow(InvalidArgumentException::class, 'initialises no column manager');
});

it('leaves every refusal alone in an ordinary headed table', function () {
    $props = Table::make('plain')
        ->columns([
            TextColumn::make('title'),
            TextColumn::make('when')->toggleable()->fixed(),
        ])
        ->reorderableColumns()
        ->records(inboxRows())
        ->toNode()['props'];

    expect($props['reorderableColumns'])->toBeTrue()
        ->and($props['columns'][1])->toHaveKey('toggleable', true)
        ->and($props['columns'][1])->toHaveKey('fixed', true);
});

it('resolves a dot-path key inside a container', function () {
    $props = Table::make('inbox')
        ->columns([
            Split::make([
                Stack::make([
                    TextColumn::make('data.title')->label('Title'),
                    TextColumn::make('data.body')->label('Body'),
                ]),
            ]),
        ])
        ->records([
            ['_key' => '1', 'data' => ['title' => 'Backup finished', 'body' => 'All volumes.']],
        ])
        ->toNode()['props'];

    expect($props['rows'][0])->toBe([
        '_key' => '1',
        'data.title' => 'Backup finished',
        'data.body' => 'All volumes.',
    ]);
});

it('emits a structured cell from inside a container', function () {
    $props = layoutTable([
        Split::make([
            TextColumn::make('title'),
            TextColumn::make('when')->tooltip(static fn (string $state): string => 'Received '.$state),
        ]),
    ])->toNode()['props'];

    expect($props['rows'][0]['when'])->toBe(['value' => '2h', 'tooltip' => 'Received 2h']);
});

it('whitelists a sort declared on a column inside a container', function () {
    $props = layoutTable([
        Split::make([TextColumn::make('title'), TextColumn::make('when')->sortable()]),
    ])->defaultSort('when')->records(onePage(inboxRows()))->toNode()['props'];

    expect($props['sort'])->toBe(['column' => 'when', 'direction' => 'asc'])
        ->and($props['columns'][0]['children'][1])->toHaveKey('sortable', true);
});

it('refuses a default sort on a column that is nowhere in the tree', function () {
    expect(fn () => layoutTable([Split::make([TextColumn::make('title')])])->defaultSort('missing')->toNode())
        ->toThrow(InvalidArgumentException::class, 'The default sort column "missing" is not a declared column.');
});

it('enables search from a column inside a container', function () {
    $props = layoutTable([
        Split::make([TextColumn::make('title')->searchable(), TextColumn::make('when')]),
    ])->records(fn (): array => inboxRows())->toNode()['props'];

    expect($props['search'])->toBe(['enabled' => true]);
});

it('keeps an editable column working inside a container', function () {
    $props = layoutTable([
        Split::make([
            TextColumn::make('title'),
            ToggleColumn::make('pinned')->updateStateUsing('/inbox/{key}/pin'),
        ]),
    ])->toNode()['props'];

    $toggle = $props['columns'][0]['children'][1];

    expect($toggle['type'])->toBe('toggle')
        ->and($toggle['editable']['url'])->toBe('/inbox/{key}/pin');
});

it('refuses the same column key declared twice anywhere in the tree', function () {
    // A row is a map keyed by column, so the second declaration would silently
    // replace the first. A header row makes that visible; a layout tree does
    // not, and its shape actively encourages scattering one field across
    // containers.
    expect(fn () => layoutTable([
        Split::make([
            Stack::make([TextColumn::make('title'), TextColumn::make('when')]),
            Panel::make([TextColumn::make('when')->label('Received at')]),
        ]),
    ]))->toThrow(InvalidArgumentException::class, 'The column key "when" is declared twice');
});
