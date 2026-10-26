<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\PaginationMode;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * API review round 2, D20 and the column half of D10.
 *
 * D20 (option B): `sortable(array)` follows v5 exactly, including the reversal. v5's
 * `CanBeSortable::sortable()` stores the list and `InteractsWithTableQuery::applySort()` iterates
 * `array_reverse($this->getSortColumns(...))`, so `sortable(['a', 'b'])` emits `ORDER BY b, a`,
 * and the last entry leads. The first test pins that against the SQL, with the written order as
 * its control.
 *
 * D10: a column keyed by one of the names a serialized row carries for itself would overwrite it.
 */
class SortListRow extends Model
{
    protected $table = 'sort_list_rows';

    protected $guarded = [];

    public $timestamps = false;

    /**
     * @return BelongsTo<SortListOwner, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(SortListOwner::class, 'owner_id');
    }
}

class SortListOwner extends Model
{
    protected $table = 'sort_list_owners';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('sort_list_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('sort_list_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('grouping');
        $table->string('name');
        $table->foreignId('owner_id')->nullable();
    });

    SortListOwner::insert([['id' => 1, 'name' => 'Zed'], ['id' => 2, 'name' => 'Amy']]);

    // Under `name, grouping` the ids run 3, 1, 2; under `grouping, name` they run 3, 2, 1.
    SortListRow::insert([
        ['id' => 1, 'grouping' => 'b', 'name' => 'Ada', 'owner_id' => 1],
        ['id' => 2, 'grouping' => 'a', 'name' => 'Zoe', 'owner_id' => 2],
        ['id' => 3, 'grouping' => 'a', 'name' => 'Ada', 'owner_id' => 2],
    ]);
});

afterEach(function (): void {
    Schema::dropIfExists('sort_list_rows');
    Schema::dropIfExists('sort_list_owners');
});

/**
 * @param  array<string, mixed>  $query
 * @return list<int>
 */
function sortListKeys(Table $table, array $query = []): array
{
    app()->instance('request', Request::create('/rows', 'GET', $query));

    return array_map(intval(...), array_column($table->toNode()['props']['rows'], '_key'));
}

function sortListTable(TextColumn $column): Table
{
    return Table::make('rows')
        ->query(SortListRow::query())
        ->columns([$column, TextColumn::make('grouping')]);
}

it('applies a sortable() list in reverse, as v5 does, and the last entry leads', function (): void {
    DB::enableQueryLog();

    $reversed = sortListKeys(sortListTable(TextColumn::make('name')->sortable(['grouping', 'name'])), ['sort' => 'name']);

    $select = collect(DB::getQueryLog())->pluck('query')->first(static fn (string $sql): bool => str_contains($sql, 'order by'));

    DB::disableQueryLog();

    expect($select)->toContain('order by "name" asc, "grouping" asc, "sort_list_rows"."id" asc')
        ->and($reversed)->toBe([3, 1, 2]);

    // The control: the same two attributes written the other way round give the other order, so
    // the assertion above is the reversal and not an accident of the data.
    expect(sortListKeys(sortListTable(TextColumn::make('name')->sortable(['name', 'grouping'])), ['sort' => 'name']))->toBe([3, 2, 1]);
});

it('gives every attribute in the list the clicked direction', function (): void {
    DB::enableQueryLog();

    $keys = sortListKeys(sortListTable(TextColumn::make('name')->sortable(['grouping', 'name'])), ['sort' => '-name']);

    $select = collect(DB::getQueryLog())->pluck('query')->first(static fn (string $sql): bool => str_contains($sql, 'order by'));

    DB::disableQueryLog();

    expect($select)->toContain('order by "name" desc, "grouping" desc, "sort_list_rows"."id" desc')
        ->and($keys)->toBe([2, 1, 3]);
});

it('applies a sortable() list wherever the column is ordered by name, a default sort included', function (): void {
    $table = fn (): Table => sortListTable(TextColumn::make('name')->sortable(['grouping', 'name']))->defaultSort('name');

    expect(sortListKeys($table()))->toBe([3, 1, 2]);

    // The controls: a column with no list orders by its own key under the same default sort, and
    // the list written the other way round gives the other order.
    expect(sortListKeys(sortListTable(TextColumn::make('name')->sortable())->defaultSort('name')))->toBe([1, 3, 2])
        ->and(sortListKeys(sortListTable(TextColumn::make('name')->sortable(['name', 'grouping']))->defaultSort('name')))->toBe([3, 2, 1]);
});

it('orders a clicked list column once, and keeps the other declared members behind it', function (): void {
    DB::enableQueryLog();

    $keys = sortListKeys(
        Table::make('rows')
            ->query(SortListRow::query())
            ->columns([TextColumn::make('name')->sortable(['grouping', 'name']), TextColumn::make('grouping')->sortable()])
            ->defaultSort(['name' => 'asc', 'grouping' => 'desc']),
        ['sort' => 'name'],
    );

    $select = collect(DB::getQueryLog())->pluck('query')->first(static fn (string $sql): bool => str_contains($sql, 'order by'));

    DB::disableQueryLog();

    // The declared `name` member is the clicked column, so it is replaced rather than repeated; the
    // declared `grouping` member stays behind it as a tiebreaker, which orders nothing here
    // because the list already reached it.
    expect(substr_count((string) $select, '"name" asc'))->toBe(1)
        ->and($select)->toContain('order by "name" asc, "grouping" asc, "grouping" desc')
        ->and($keys)->toBe([3, 1, 2]);
});

it('orders a sortUsing column once, though its expression names another attribute than its key', function (): void {
    // Declared and clicked members are matched by the column's key, not by what the expression
    // resolves to, so the declared `name` member is the clicked one and no clause repeats.
    $table = fn (): Table => Table::make('rows')
        ->query(SortListRow::query())
        ->columns([TextColumn::make('name')->sortable(sortUsing: fn (string $direction): SortExpression => SortExpression::column('grouping')->{$direction === 'desc' ? 'descending' : 'ascending'}())])
        ->defaultSort('name');

    $orderBy = function (array $query) use ($table): string {
        DB::flushQueryLog();
        DB::enableQueryLog();

        sortListKeys($table(), $query);

        $select = collect(DB::getQueryLog())->pluck('query')->first(static fn (string $sql): bool => str_contains($sql, 'order by'));

        DB::disableQueryLog();

        return (string) $select;
    };

    expect($orderBy([]))->toContain('order by "grouping" asc, "sort_list_rows"."id" asc')
        ->and($orderBy(['sort' => '-name']))->toContain('order by "grouping" desc, "sort_list_rows"."id" desc');
});

it('orders by a relation path in the list, applied in reverse like any entry', function (): void {
    $table = fn (array $list): Table => Table::make('rows')
        ->query(SortListRow::query())
        ->columns([TextColumn::make('name')->sortable($list)]);

    // owner.name leads: Amy's two rows by name (3, 2), then Zed's (1).
    expect(sortListKeys($table(['name', 'owner.name']), ['sort' => 'name']))->toBe([3, 2, 1])
        ->and(sortListKeys($table(['owner.name', 'name']), ['sort' => 'name']))->toBe([3, 1, 2]);
});

it('checks a path in the list is queryable, where the column key alone would not have been', function (): void {
    $table = fn (string $path): Table => Table::make('rows')
        ->query(SortListRow::query())
        ->columns([TextColumn::make('name')->sortable([$path])]);

    expect(fn () => sortListKeys($table('meta.title')))->toThrow(InvalidArgumentException::class, 'neither a relation nor a JSON cast')
        ->and(sortListKeys($table('owner.name')))->toHaveCount(3);
});

it('refuses a cursor table a list that holds a relation path, and carries a plain list', function (): void {
    $cursor = fn (array $list): Table => Table::make('rows')
        ->query(SortListRow::query())
        ->columns([TextColumn::make('name')->sortable($list)])
        ->paginationMode(PaginationMode::Cursor);

    expect(fn () => sortListKeys($cursor(['grouping', 'owner.name'])))->toThrow(LogicException::class, '[owner.name]')
        ->and(sortListKeys($cursor(['grouping', 'name'])))->toHaveCount(3);
});

it('refuses a sortable() list on a records() closure, which orders its own query', function (): void {
    $closure = fn (TextColumn $column): Table => Table::make('rows')
        ->records(fn (): array => [['_key' => '1', 'name' => 'Ada']])
        ->columns([$column]);

    expect(fn () => sortListKeys($closure(TextColumn::make('name')->sortable(['grouping', 'name']))))
        ->toThrow(LogicException::class, 'its column "name" passes a sortable() list')
        ->and(sortListKeys($closure(TextColumn::make('name')->sortable())))->toBe([1]);
});

it('keeps a sortable() list off the wire, which carries the same sortable flag as a plain one', function (): void {
    $plain = TextColumn::make('name')->sortable()->toArray();
    $listed = TextColumn::make('name')->sortable(['grouping', 'name'])->toArray();

    expect($listed)->toBe($plain)
        ->and($listed['sortable'])->toBeTrue();
});

it('lets a later sortable() call replace the list', function (): void {
    // Replaced, the column orders by its own key again: name then the id tiebreak, where the list
    // `grouping, name` would have ordered by name then grouping.
    expect(sortListKeys(sortListTable(TextColumn::make('name')->sortable(['grouping', 'name'])), ['sort' => 'name']))->toBe([3, 1, 2])
        ->and(sortListKeys(sortListTable(TextColumn::make('name')->sortable(['grouping', 'name'])->sortable()), ['sort' => 'name']))->toBe([1, 3, 2])
        ->and(TextColumn::make('name')->sortable(['name'])->sortable(false)->toArray())->not->toHaveKey('sortable');
});

it('refuses a sortable() list that could never run or order twice', function (): void {
    expect(fn () => TextColumn::make('name')->sortable([]))
        ->toThrow(InvalidArgumentException::class, 'The column [name] passes an empty sortable() list, so there is nothing to order by.')
        ->and(fn () => TextColumn::make('name')->sortable(['a'], sortUsing: fn (string $direction): SortExpression => SortExpression::column('a')))
        ->toThrow(InvalidArgumentException::class, 'The column [name] passes both a sortable() list and sortUsing(), and the closure would replace the list, so the list could never run.')
        ->and(fn () => TextColumn::make('name')->sortable(['a', 'a']))
        ->toThrow(InvalidArgumentException::class, 'The sortable() list on column [name] orders each attribute once, and one is named twice.')
        ->and(fn () => TextColumn::make('name')->sortable(['a', '']))
        ->toThrow(InvalidArgumentException::class, 'The sortable() list on column [name] names attributes, so no entry may be an empty string.');

    // The controls: one distinct entry builds, and sortUsing without a list is untouched.
    expect(TextColumn::make('name')->sortable(['a'])->sortable)->toBeTrue()
        ->and(TextColumn::make('name')->sortable(sortUsing: fn (string $direction): SortExpression => SortExpression::column('a'))->sortable)->toBeTrue();
});

// ---------------------------------------------------------------------------
// sortable(Closure), the boolean condition (the D1 closure sweep, as v5 reads it)
// ---------------------------------------------------------------------------

it('resolves a sortable() closure as the boolean condition where the sort whitelist reads it', function (): void {
    $table = fn (bool $allowed): Table => sortListTable(TextColumn::make('name')->sortable(fn (): bool => $allowed));

    // Allowed, the clicked column sorts and the header affordance is on the wire.
    expect(sortListKeys($table(true), ['sort' => 'name']))->toBe([1, 3, 2])
        ->and(TextColumn::make('name')->sortable(fn (): bool => true)->toArray()['sortable'])->toBeTrue();

    // Refused, the same click is ignored and the base order stands, with no affordance. The
    // control above is what makes this a refusal and not a column that never sorted.
    expect(sortListKeys($table(false), ['sort' => '-name']))->toBe([1, 2, 3])
        ->and(TextColumn::make('name')->sortable(fn (): bool => false)->toArray())->not->toHaveKey('sortable');
});

it('reads the request, not a record, in a sortable() closure, per request', function (): void {
    $table = fn (): Table => sortListTable(TextColumn::make('name')->sortable(fn (): bool => request()->boolean('admin')));

    expect(sortListKeys($table(), ['sort' => '-name', 'admin' => '1']))->toBe([2, 3, 1])
        ->and(sortListKeys($table(), ['sort' => '-name']))->toBe([1, 2, 3]);
});

it('refuses a sortable() closure that asks for the record, which a column has none of', function (): void {
    expect(fn (): array => TextColumn::make('name')->sortable(fn ($record): bool => true)->toArray())
        ->toThrow(InvalidArgumentException::class, 'Unable to resolve closure parameter $record')
        ->and(TextColumn::make('name')->sortable(fn (): bool => true)->toArray()['sortable'])->toBeTrue();
});

it('lets a sortable() closure condition ride with sortUsing, and replaces it with a later call', function (): void {
    $expression = fn (string $direction): SortExpression => SortExpression::column('grouping');

    expect(TextColumn::make('name')->sortable(fn (): bool => true, sortUsing: $expression)->sortable)->toBeTrue()
        ->and(TextColumn::make('name')->sortable(fn (): bool => true)->sortable(false)->sortable)->toBeFalse()
        ->and(TextColumn::make('name')->sortable(false)->sortable(fn (): bool => true)->sortable)->toBeTrue()
        ->and(fn () => TextColumn::make('name')->sortable(false, sortUsing: $expression))->toThrow(InvalidArgumentException::class, 'passes sortUsing() while declaring itself not sortable');
});

// ---------------------------------------------------------------------------
// D10, the column half
// ---------------------------------------------------------------------------

it('refuses a column keyed by a name the serialized row carries for itself', function (string $key): void {
    expect(fn () => TextColumn::make($key))
        ->toThrow(InvalidArgumentException::class, sprintf('The column key "%s" is one of the names a table row carries for itself (_key, _url, _selectable, _class, _hiddenActions, _actionUrls, _label)', $key))
        ->and(fn () => ToggleColumn::make($key))->toThrow(InvalidArgumentException::class, $key)
        ->and(fn () => ImageColumn::make($key))->toThrow(InvalidArgumentException::class, $key);
})->with(['_key', '_url', '_selectable', '_class', '_hiddenActions', '_actionUrls', '_label']);

it('keeps the refused names equal to the keys a row actually carries', function (): void {
    $table = Table::make('rows')
        ->records([['_key' => '7', 'name' => 'Ada']])
        ->columns([TextColumn::make('name')])
        ->recordUrl('/rows/{key}')
        ->recordClasses(fn (): string => 'row')
        ->checkIfRecordIsSelectableUsing(fn (): bool => false);

    app()->instance('request', Request::create('/rows'));

    $row = $table->toNode()['props']['rows'][0];

    expect(array_values(array_intersect(Table::RESERVED_ROW_KEYS, array_keys($row))))->toBe(['_key', '_url', '_selectable', '_class'])
        ->and(array_diff(array_keys($row), ['name'], Table::RESERVED_ROW_KEYS))->toBe([]);
});

it('builds a column whose key only looks like a reserved name', function (string $key): void {
    expect(TextColumn::make($key)->key)->toBe($key);
})->with(['key', 'label', 'url', '_id', '__key', '_keys', '_Key']);
