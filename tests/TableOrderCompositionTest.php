<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/**
 * Ordering composition (ADR-0038 Q1 and Q2). A real model on in-memory sqlite,
 * because the claim under test is about SQL: which ORDER BY clauses reach the
 * driver, in which order, when a base query already carries its own.
 */
class OrderedRow extends Model
{
    protected $table = 'ordered_rows';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('ordered_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('grouping');
        $table->string('name');
        $table->string('created_at');
    });

    // created_at deliberately runs OPPOSITE to id, so a base ->latest() and any
    // table-stated order produce different row orders and the pins can tell
    // which one reached the database.
    OrderedRow::insert([
        ['id' => 1, 'grouping' => 'b', 'name' => 'Ada', 'created_at' => '2020-01-03 00:00:00'],
        ['id' => 2, 'grouping' => 'a', 'name' => 'Zoe', 'created_at' => '2020-01-02 00:00:00'],
        ['id' => 3, 'grouping' => 'a', 'name' => 'Ada', 'created_at' => '2020-01-01 00:00:00'],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('ordered_rows');
});

/** @return list<int> The serialized rows' keys, in the order the table produced them. */
function orderedKeys(Table $table, Request $request = new Request): array
{
    app()->instance('request', $request);

    return array_map(intval(...), array_column($table->toNode()['props']['rows'], '_key'));
}

it('lets a clicked sort replace the base query ordering', function () {
    // The defect ADR-0038 Q1 fixed: serializeQuery APPENDED its orderBy, so a
    // base ->latest() kept the first ORDER BY slot and the reader's chosen sort
    // was a tiebreaker that never broke a tie. The header flipped and the rows
    // did not move.
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query()->latest())
            ->columns([TextColumn::make('name')->sortable(), TextColumn::make('grouping')->sortable()]),
        Request::create('/rows', 'GET', ['sort' => 'grouping']),
    );

    // grouping asc, and NOT [1, 2, 3], which is what the base ->latest() gives.
    expect($keys)->toBe([2, 3, 1]);
});

it('leaves the base query ordering alone when the table states no order', function () {
    // The other half of the contract: the table only takes ownership of the
    // ordering when it has one to state. A table with no defaultSort and no
    // request sort hands the builder's own order straight through, which is what
    // makes a pre-ordered relation a usable data source.
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query()->latest())
            ->columns([TextColumn::make('name')->sortable()]),
    );

    expect($keys)->toBe([1, 2, 3]);
});

it('lets a declared default sort replace the base query ordering too', function () {
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query()->latest())
            ->columns([TextColumn::make('name')->sortable()])
            ->defaultSort('name', 'asc'),
    );

    // name asc with the id tie broken by nothing in particular, so assert only
    // what the ordering guarantees: both Adas precede Zoe.
    expect(array_slice($keys, 2))->toBe([2]);
});

it('emits exactly the ORDER BY the table states, with no base clause left behind', function () {
    // The row-order pins above would also pass if the base clause survived and
    // merely happened not to matter. This one reads the SQL.
    DB::enableQueryLog();

    orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query()->latest())
            ->columns([TextColumn::make('name')->sortable()]),
        Request::create('/rows', 'GET', ['sort' => '-name']),
    );

    $select = collect(DB::getQueryLog())
        ->pluck('query')
        ->first(static fn (string $sql): bool => str_contains($sql, 'order by'));

    DB::disableQueryLog();

    expect($select)->toContain('order by "name" desc')
        ->and($select)->not->toContain('created_at');
});

it('breaks ties with a declared secondary sort', function () {
    // "Unread first, newest within" is the case that was unsayable: a single
    // column/direction pair could state the grouping or the recency, never both.
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('grouping')->sortable(), TextColumn::make('name')->sortable()])
            ->defaultSort(['grouping' => 'asc', 'name' => 'desc']),
    );

    expect($keys)->toBe([2, 3, 1]);
});

it('keeps a declared secondary as the tiebreaker under a clicked sort', function () {
    // The composition rule: the click owns the primary slot, and every declared
    // pair it did not name follows in declaration order. Without it, clicking a
    // column with ties would scramble the rows inside each group on every
    // request, because nothing would order them.
    $table = fn (): Table => Table::make('rows')
        ->query(OrderedRow::query())
        ->columns([TextColumn::make('grouping')->sortable(), TextColumn::make('name')->sortable()])
        ->defaultSort(['grouping' => 'asc', 'name' => 'asc']);

    // grouping desc primary: b first, then the two a rows by the declared name asc.
    expect(orderedKeys($table(), Request::create('/rows', 'GET', ['sort' => '-grouping'])))->toBe([1, 3, 2]);

    // Clicking the SECOND declared column drops that pair (a column cannot be
    // ordered twice) and keeps the first as the tiebreaker: Ada before Ada by
    // grouping asc, then Zoe.
    expect(orderedKeys($table(), Request::create('/rows', 'GET', ['sort' => 'name'])))->toBe([3, 1, 2]);
});

it('serializes only the primary sort, so a secondary never becomes user state', function () {
    app()->instance('request', new Request);

    $props = Table::make('rows')
        ->query(OrderedRow::query())
        ->columns([TextColumn::make('grouping')->sortable(), TextColumn::make('name')->sortable()])
        ->defaultSort(['grouping' => 'asc', 'name' => 'desc'])
        ->toNode()['props'];

    // A secondary is a table declaration, not a reader's choice: it has no
    // header affordance, no URL parameter, and nothing for the renderer to draw.
    expect($props['sort'])->toBe(['column' => 'grouping', 'direction' => 'asc']);
});

it('still resolves a namespaced sort parameter into the same composition', function () {
    // ADR-0037 regression: the sort the composition reads comes from the table's
    // own slice of the query string, so a namespaced table must compose exactly
    // as an unnamespaced one does.
    $keys = orderedKeys(
        Table::make('rows')
            ->queryStringIdentifier('rows')
            ->query(OrderedRow::query()->latest())
            ->columns([TextColumn::make('grouping')->sortable(), TextColumn::make('name')->sortable()])
            ->defaultSort(['grouping' => 'asc', 'name' => 'asc']),
        Request::create('/rows', 'GET', ['rows' => ['sort' => '-grouping']]),
    );

    expect($keys)->toBe([1, 3, 2]);
});

it('rejects a default sort direction that is neither asc nor desc, in either form', function () {
    expect(fn (): Table => Table::make('rows')->defaultSort('name', 'sideways'))
        ->toThrow(InvalidArgumentException::class, 'must be "asc" or "desc"')
        ->and(fn (): Table => Table::make('rows')->defaultSort(['name' => 'sideways']))
        ->toThrow(InvalidArgumentException::class, 'must be "asc" or "desc"');
});

it('rejects an empty pair list and a direction passed beside one', function () {
    expect(fn (): Table => Table::make('rows')->defaultSort([]))
        ->toThrow(InvalidArgumentException::class, 'at least one column')
        ->and(fn (): Table => Table::make('rows')->defaultSort(['name' => 'asc'], 'desc'))
        ->toThrow(InvalidArgumentException::class, 'carries its own direction');
});
