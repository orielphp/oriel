<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/*
 * v5's Table::modifyQueryUsing(): a scope appended to the table's own query and applied wherever
 * the table reads it, so the rows, the count, the search, the filters, the selection, a reorder and
 * a single-record lookup all sit inside it. The scope is grouped apart from what the table adds
 * around it, so an orWhere in it cannot widen the query.
 */
class TqsRow extends Model
{
    protected $table = 'tqs_rows';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('tqs_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('bucket');
        $table->string('owner')->default('me');
        $table->integer('position')->nullable();
        $table->integer('amount')->default(0);
    });

    TqsRow::insert([
        ['id' => 1, 'name' => 'alpha', 'bucket' => 'a', 'owner' => 'me', 'position' => 10, 'amount' => 1],
        ['id' => 2, 'name' => 'bravo', 'bucket' => 'b', 'owner' => 'me', 'position' => 20, 'amount' => 2],
        ['id' => 3, 'name' => 'charlie', 'bucket' => 'a', 'owner' => 'you', 'position' => 30, 'amount' => 4],
        ['id' => 4, 'name' => 'delta', 'bucket' => 'b', 'owner' => 'you', 'position' => 40, 'amount' => 8],
        ['id' => 5, 'name' => 'echo', 'bucket' => 'a', 'owner' => 'me', 'position' => 50, 'amount' => 16],
    ]);
});

afterEach(function (): void {
    Schema::dropIfExists('tqs_rows');
});

function tqsTable(?Closure $scope = null, array $request = []): Table
{
    app()->instance('request', Request::create('/rows', 'GET', $request));

    $table = Table::make('rows')
        ->query(TqsRow::query())
        ->columns([TextColumn::make('name')->searchable()->sortable(), TextColumn::make('amount')->summarize(Sum::make())])
        ->filters([SelectFilter::make('owner')->options(['me' => 'Me', 'you' => 'You'])])
        ->paginationPageOptions([10, 25]);

    return $scope === null ? $table : $table->modifyQueryUsing($scope);
}

/** @return list<string> */
function tqsNames(Table $table): array
{
    return array_column($table->toNode()['props']['rows'] ?? [], 'name');
}

it('narrows the rows, and leaves an unscoped table alone', function () {
    expect(tqsNames(tqsTable()))->toBe(['alpha', 'bravo', 'charlie', 'delta', 'echo'])
        ->and(tqsNames(tqsTable(fn (Builder $query) => $query->where('bucket', 'a'))))->toBe(['alpha', 'charlie', 'echo']);
});

it('counts, searches, filters and sums inside the scope', function () {
    $scope = fn (Builder $query) => $query->where('bucket', 'a');

    $props = tqsTable($scope)->toNode()['props'];

    expect($props['pagination']['total'])->toBe(3)
        ->and(tqsNames(tqsTable($scope, ['search' => 'bravo'])))->toBe([])
        ->and(tqsNames(tqsTable($scope, ['search' => 'echo'])))->toBe(['echo'])
        ->and(tqsNames(tqsTable($scope, ['filter' => ['owner' => ['value' => 'me']]])))->toBe(['alpha', 'echo'])
        ->and(json_encode(tqsTable($scope)->toNode()['props']['summaries'] ?? null))->toContain('21');
});

it('groups a leading orWhere so it cannot widen the query around it', function (Closure $scope) {
    app()->instance('request', Request::create('/rows'));

    $table = Table::make('rows')
        ->query(TqsRow::query()->where('owner', 'me'))
        ->columns([TextColumn::make('name')])
        ->modifyQueryUsing($scope);

    // owner me AND (bucket b): only bravo, never delta (owner you, bucket b).
    expect(array_column($table->toNode()['props']['rows'], 'name'))->toBe(['bravo']);
})->with([
    'a leading orWhere' => [fn (Builder $query) => $query->orWhere('bucket', 'b')],
    'an orWhere after a where' => [fn (Builder $query) => $query->where('bucket', 'b')->orWhere('bucket', 'b')],
    'a raw or' => [fn (Builder $query) => $query->whereRaw("bucket = 'b'", [], 'or')],
]);

it('composes an ordering with the table\'s own sort, as a base ordering does', function () {
    $latest = fn (Builder $query) => $query->orderBy('position', 'desc');

    expect(tqsNames(tqsTable($latest)))->toBe(['echo', 'delta', 'charlie', 'bravo', 'alpha'])
        ->and(tqsNames(tqsTable($latest, ['sort' => 'name'])))->toBe(['alpha', 'bravo', 'charlie', 'delta', 'echo']);
});

it('appends scopes in order and hands each the builder and whether a record is being resolved', function () {
    $seen = [];
    $table = tqsTable(function (Builder $query, bool $isResolvingRecord) use (&$seen) {
        $seen[] = ['first', $isResolvingRecord];

        return $query->where('bucket', 'a');
    })->modifyQueryUsing(function (Builder $query, bool $isResolvingRecord) use (&$seen): void {
        $seen[] = ['second', $isResolvingRecord];
        $query->where('owner', 'me');
    });

    expect(tqsNames($table))->toBe(['alpha', 'echo'])
        ->and($seen)->toContain(['first', false], ['second', false])
        ->and($table->findRecord('1', Request::create('/rows')))->not->toBeNull()
        ->and($table->findRecord('3', Request::create('/rows')))->toBeNull()
        ->and($seen)->toContain(['first', true], ['second', true]);
});

it('reads the scoped query for a selection, the matching keys and a single record', function () {
    $table = tqsTable(fn (Builder $query) => $query->where('bucket', 'a'));
    $request = Request::create('/rows');

    expect($table->filteredQuery($request)?->pluck('id')->all())->toBe([1, 3, 5])
        ->and($table->matchingKeys($request))->toBe(['1', '3', '5'])
        ->and($table->findRecord('2', $request))->toBeNull()
        ->and($table->findRecord('3', $request)?->getKey())->toBe(3);
});

it('reorders only what the scope holds', function () {
    app()->instance('request', Request::create('/rows'));

    $table = Table::make('rows')
        ->query(TqsRow::query())
        ->columns([TextColumn::make('name')])
        ->reorderable('position')
        ->reorderUsing('/rows/reorder', 'patch')
        ->modifyQueryUsing(fn (Builder $query) => $query->where('bucket', 'a'));

    $table->applyReorder(['5', '1', '2']);

    // 2 is outside the scope and drops out; 1 and 5 permute the positions they held.
    expect(TqsRow::query()->orderBy('id')->pluck('position', 'id')->all())->toBe([1 => 50, 2 => 20, 3 => 30, 4 => 40, 5 => 10]);
});

it('returns the scoped query from getQuery() without stacking it', function () {
    $table = tqsTable(fn (Builder $query) => $query->where('bucket', 'a'));

    expect(count($table->getQuery()->getQuery()->wheres))->toBe(1)
        ->and(count($table->getQuery()->getQuery()->wheres))->toBe(1);
});

it('refuses a scope that returns something other than the builder it was given', function (Closure $scope, string $message) {
    expect(fn () => tqsNames(tqsTable($scope)))->toThrow(InvalidArgumentException::class, 'must return the builder it was given or nothing; '.$message);
})->with([
    'another builder' => [fn (Builder $query) => TqsRow::query()->where('bucket', 'a'), 'it returned another builder'],
    'not a builder' => [fn (Builder $query) => 'a', 'it returned string'],
]);

it('refuses a scope where there is no query to narrow', function (Closure $table) {
    expect(fn () => $table()->toNode())->toThrow(LogicException::class, 'modifyQueryUsing()');
})->with([
    'a records() array' => [fn () => Table::make('rows')->columns([TextColumn::make('name')])->records([['_key' => '1', 'name' => 'a']])->modifyQueryUsing(fn (Builder $query) => $query)],
    'a records() closure' => [fn () => Table::make('rows')->columns([TextColumn::make('name')])->records(fn (): array => [])->modifyQueryUsing(fn (Builder $query) => $query)],
]);

it('resolves a selection inside the scope, whether or not the filters bound it', function (bool $deselectWhenFiltered) {
    $table = tqsTable(fn (Builder $query) => $query->where('bucket', 'a'))
        ->toolbarActions([BulkAction::make('Archive')->action('/rows/archive')])
        ->deselectAllRecordsWhenFiltered($deselectWhenFiltered);
    $post = fn (array $body): Request => Request::create('/rows/archive', 'POST', $body);

    // Row 2 sits outside the scope: a claim on it drops out, and select-all never reaches it.
    expect($table->selectedKeys($post(['mode' => 'explicit', 'records' => ['1', '2', '3']])))->toBe(['1', '3'])
        ->and($table->selectedKeys($post(['mode' => 'all', 'deselected' => ['3']])))->toBe(['1', '5']);
})->with([true, false]);
