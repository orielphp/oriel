<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/** A bare model, only used to obtain a real Builder for the mutual-exclusion guard. */
class TableTestModel extends Model {}

it('builds a minimal text column with only its key', function () {
    expect(TextColumn::make('name')->toArray())->toBe(['key' => 'name', 'label' => 'Name']);
});

// ADR-0024 amendment: an unlabeled column derives its header from the key via
// the exact Filament v5 column transform (sentence case; the v5 dot-segment
// chain keeps the FIRST segment of a two-segment key). label() always wins.
it('derives a sentence-case label from the key when label() was never called', function (string $key, string $label) {
    expect(TextColumn::make($key)->toArray())->toBe(['key' => $key, 'label' => $label]);
})->with([
    ['email_verified_at', 'Email verified at'],
    ['createdAt', 'Created at'],
    ['is-admin', 'Is admin'],
    ['author.name', 'Author'],
]);

it('prefers an explicit label() over the derived one', function () {
    expect(TextColumn::make('created_at')->label('Registered')->toArray())
        ->toBe(['key' => 'created_at', 'label' => 'Registered']);
});

it('adds the label and omits sortable when false', function () {
    expect(TextColumn::make('name')->label('Name')->sortable(false)->toArray())
        ->toBe(['key' => 'name', 'label' => 'Name']);
});

it('marks a column sortable on the wire', function () {
    expect(TextColumn::make('name')->sortable()->toArray())
        ->toBe(['key' => 'name', 'label' => 'Name', 'sortable' => true]);
});

it('formats a date, a datetime, and a number at serialization', function () {
    expect(TextColumn::make('d')->date('Y-m-d')->format('2026-07-15 10:30:00'))->toBe('2026-07-15')
        ->and(TextColumn::make('d')->dateTime('Y-m-d H:i')->format('2026-07-15 10:30:00'))->toBe('2026-07-15 10:30')
        ->and(TextColumn::make('n')->numeric(2)->format(1234.5))->toBe('1,234.50');
});

it('passes an unformatted value through and keeps null as null', function () {
    expect(TextColumn::make('name')->format('Ada'))->toBe('Ada')
        ->and(TextColumn::make('created_at')->dateTime()->format(null))->toBeNull()
        ->and(TextColumn::make('score')->numeric()->format(null))->toBeNull();
});

it('requires a non-empty table id', function () {
    Table::make();
})->throws(InvalidArgumentException::class);

it('rejects an empty table id', function () {
    Table::make('');
})->throws(InvalidArgumentException::class);

it('requires at least one column', function () {
    Table::make('members')->records([])->toNode();
})->throws(InvalidArgumentException::class);

it('rejects setting both records and query', function () {
    Table::make('members')->records([])->query(TableTestModel::query());
})->throws(InvalidArgumentException::class);

it('rejects setting both query and records', function () {
    Table::make('members')->query(TableTestModel::query())->records([]);
})->throws(InvalidArgumentException::class);

it('rejects an invalid default sort direction', function () {
    Table::make('members')->defaultSort('name', 'sideways');
})->throws(InvalidArgumentException::class);

it('rejects a default sort on an undeclared column', function () {
    Table::make('members')
        ->columns([TextColumn::make('name')])
        ->defaultSort('ghost')
        ->records([])
        ->toNode();
})->throws(InvalidArgumentException::class);

it('normalises the default sort direction and emits it on the wire', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')->sortable()])
        ->defaultSort('name', 'DESC')
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    expect($node['props']['sort'])->toBe(['column' => 'name', 'direction' => 'desc']);
});

it('serializes only declared column keys plus the row key', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name'), TextColumn::make('email')])
        ->records([
            ['_key' => '7', 'name' => 'Ada', 'email' => 'ada@example.com', 'secret' => 'do-not-leak'],
        ])
        ->toNode();

    expect($node['props']['rows'])->toBe([
        ['_key' => '7', 'name' => 'Ada', 'email' => 'ada@example.com'],
    ])->and($node['props']['rows'][0])->not->toHaveKey('secret');
});

it('omits rows and sort when empty but always carries the translated defaults', function () {
    // Rows, sort, and the empty-state description stay minimized when empty, but
    // the empty-state heading and the per-page label are always-present
    // translated defaults (ADR-0014).
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->records([])
        ->toNode();

    expect($node)->toBe([
        'type' => 'table',
        'props' => [
            'id' => 'members',
            'columns' => [['key' => 'name', 'label' => 'Name']],
            'pagination' => [
                'page' => 1,
                'perPage' => 10,
                'total' => 0,
                'lastPage' => 1,
                'pageOptions' => [5, 10, 25, 50],
            ],
            'emptyStateHeading' => 'No records',
            'translations' => [
                'perPage' => 'Rows per page',
                'perPageAll' => 'All',
                'paginationPrevious' => 'Previous page',
                'paginationNext' => 'Next page',
                'paginationMore' => 'More pages',
                'paginationSummary' => 'Showing :first to :last of :total results',
            ],
        ],
    ]);
});

it('falls back to the list position when a record carries no row key', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->records([['name' => 'Ada'], ['name' => 'Grace']])
        ->toNode();

    expect(array_column($node['props']['rows'], '_key'))->toBe(['0', '1']);
});

// Part 0b (2026-07-26, ADR-0034 amendment): the duplicate column key refusal,
// widened from the layout tree to EVERY table. A row is a map keyed by column
// key in both rendering modes, so the second declaration silently replaces the
// first either way. A header row makes the collision visible where a layout
// tree hides it, which is why layout mode found it first, but "visible if you
// look" is not a guarantee, and the two modes disagreeing about what is legal
// is its own trap.
it('refuses the same column key declared twice in a headed table', function () {
    expect(fn () => Table::make('members')->columns([
        TextColumn::make('name'),
        TextColumn::make('email'),
        TextColumn::make('name')->label('Nickname'),
    ]))->toThrow(InvalidArgumentException::class, 'The column key "name" is declared twice');
});

it('still accepts distinct column keys in a headed table', function () {
    expect(Table::make('members')->columns([
        TextColumn::make('name'),
        TextColumn::make('email'),
    ])->records([])->toNode()['props']['columns'])->toHaveCount(2);
});
