<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\ReorderTrigger;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * Record reordering (ADR-0055 D4, D5), the boundary and the permute write.
 *
 * A real model on sqlite, because posture seven is a claim about what the
 * DATABASE holds afterwards, not about what a builder was asked. The whole point
 * of permuting held values rather than assigning 1..N is that rows the reader
 * never saw keep the positions they had, and only a real table can show that.
 */
class SortedRow extends Model
{
    protected $table = 'sorted_rows';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('sorted_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('bucket')->default('a');
        $table->integer('position')->nullable();
    });

    SortedRow::insert([
        ['id' => 1, 'name' => 'alpha', 'bucket' => 'a', 'position' => 10],
        ['id' => 2, 'name' => 'bravo', 'bucket' => 'b', 'position' => 20],
        ['id' => 3, 'name' => 'charlie', 'bucket' => 'a', 'position' => 30],
        ['id' => 4, 'name' => 'delta', 'bucket' => 'b', 'position' => 40],
        ['id' => 5, 'name' => 'echo', 'bucket' => 'a', 'position' => 50],
    ]);
});

afterEach(function (): void {
    Schema::dropIfExists('sorted_rows');
});

function reorderTable(): Table
{
    return Table::make('rows')
        ->query(SortedRow::query())
        ->reorderable('position')
        ->reorderUsing('/rows/reorder', 'patch')
        ->filters([SelectFilter::make('bucket')->options(['a' => 'A', 'b' => 'B'])])
        ->paginationPageOptions([2, 10])
        ->columns([TextColumn::make('name')->searchable()->sortable()]);
}

/** Every row's position, keyed by id, read straight off the database. */
function positions(): array
{
    return SortedRow::query()->orderBy('id')->pluck('position', 'id')->all();
}

// ---------------------------------------------------------------------------
// The wire
// ---------------------------------------------------------------------------

it('emits the endpoint only when both halves were declared', function () {
    app()->instance('request', Request::create('/rows'));

    expect(reorderTable()->toNode()['props']['reorder'])->toBe([
        'url' => '/rows/reorder',
        'method' => 'patch',
    ]);
});

it('minimizes the post default away, like every other verb on the wire', function () {
    app()->instance('request', Request::create('/rows'));

    $table = Table::make('rows')
        ->query(SortedRow::query())
        ->reorderable('position')
        ->reorderUsing('/rows/reorder')
        ->columns([TextColumn::make('name')]);

    expect($table->toNode()['props']['reorder'])->toBe(['url' => '/rows/reorder']);
});

it('leaves a table that never asked for reordering byte identical', function () {
    // The positive control for every suppression below: the same table minus the
    // two calls carries no reorder prop and none of the chrome.
    app()->instance('request', Request::create('/rows'));

    $props = Table::make('rows')
        ->query(SortedRow::query())
        ->columns([TextColumn::make('name')])
        ->toNode()['props'];

    expect($props)->not->toHaveKey('reorder')
        ->and($props['translations'])->not->toHaveKey('reorderRecords')
        ->and($props['translations'])->not->toHaveKey('reorderRecordGrabbed');
});

it('carries the record-scoped chrome, never the column reorder pair', function () {
    app()->instance('request', Request::create('/rows'));

    $translations = reorderTable()->toNode()['props']['translations'];

    expect($translations)->toHaveKeys([
        'reorderRecords', 'reorderRecordsDone', 'reorderRecord',
        'reorderRecordUp', 'reorderRecordDown',
        'reorderRecordGrabbed', 'reorderRecordMoved',
        'reorderRecordDropped', 'reorderRecordCancelled',
        'reorderRecordSaved', 'reorderRecordFailed',
    ])
        // A row moves up and down; the ADR-0025 column copy says arrow keys about
        // a left/right run, which is why these are their own keys.
        ->and($translations['reorderRecordGrabbed'])->toContain('up and down');
});

// ---------------------------------------------------------------------------
// The mode (D5)
// ---------------------------------------------------------------------------

it('orders by the sequence column and drops the reader sort while the mode is on', function () {
    app()->instance('request', Request::create('/rows', 'GET', ['reordering' => '1', 'sort' => '-name']));

    $props = reorderTable()->toNode()['props'];

    expect(array_column($props['rows'], 'name'))->toBe(['alpha', 'bravo', 'charlie', 'delta', 'echo'])
        // No active sort on the wire, so the header draws no sorted column.
        ->and($props)->not->toHaveKey('sort')
        ->and($props['reorder']['active'])->toBeTrue();
});

it('honours that same sort the moment the mode is off', function () {
    // The positive control: the suppression above is only meaningful if the sort
    // it suppresses is one this table would otherwise apply.
    app()->instance('request', Request::create('/rows', 'GET', ['sort' => '-name']));

    $props = reorderTable()->toNode()['props'];

    expect(array_column($props['rows'], 'name'))->toBe(['echo', 'delta', 'charlie', 'bravo', 'alpha'])
        ->and($props['sort'])->toBe(['column' => 'name', 'direction' => 'desc']);
});

it('keeps the defaultKeySort tiebreaker behind the sequence column, where v5 returns before its own', function () {
    // Two rows tying on the same position. v5's applySortingToTableQuery()
    // early-returns at CanSortRecords.php:84-86, BEFORE its defaultKeySort block,
    // so a tie there lists in whatever order the driver felt like and a reader
    // dragging inside it sees rows jump. Oriel appends the tiebreaker.
    SortedRow::query()->whereKey(3)->update(['position' => 10]);

    app()->instance('request', Request::create('/rows', 'GET', ['reordering' => '1']));

    $rows = reorderTable()->toNode()['props']['rows'];

    expect(array_column($rows, '_key'))->toBe(['1', '3', '2', '4', '5']);
});

it('keeps pagination on while reordering, diverging from v5 by design', function () {
    // v5 switches pagination OFF by default the moment a reader enters the mode
    // (isPaginatedWhileReordering defaults false), which silently loads every
    // matching row nobody declared. D5 keeps it on so the decision agrees with
    // D2's "an unbounded load is opt-in and named".
    app()->instance('request', Request::create('/rows', 'GET', ['reordering' => '1', 'per_page' => '2']));

    $props = reorderTable()->toNode()['props'];

    expect($props['rows'])->toHaveCount(2)
        ->and($props['pagination']['lastPage'])->toBe(3);
});

// ---------------------------------------------------------------------------
// The boundary (D4)
// ---------------------------------------------------------------------------

it('refuses an empty claim whole', function () {
    $request = Request::create('/rows/reorder', 'PATCH', ['keys' => []]);

    expect(fn () => reorderTable()->validateReorder($request))->toThrow(ValidationException::class);
    expect(positions())->toBe([1 => 10, 2 => 20, 3 => 30, 4 => 40, 5 => 50]);
});

it('refuses a claim naming the same row twice', function () {
    $request = Request::create('/rows/reorder', 'PATCH', ['keys' => ['1', '3', '1']]);

    expect(fn () => reorderTable()->validateReorder($request))->toThrow(ValidationException::class);
});

it('refuses a key outside the table query entirely', function () {
    $request = Request::create('/rows/reorder', 'PATCH', ['keys' => ['1', '999']]);

    expect(fn () => reorderTable()->validateReorder($request))->toThrow(ValidationException::class);
});

it('refuses a key the ACTIVE FILTER excludes, where v5 scopes only by the persistent query', function () {
    // THE SHARPEST BOUNDARY. v5's write runs `whereIn` against getQuery(), the
    // persistent query, and never the filtered one, so a client may name any row
    // the base scope holds. Here the reader was looking at bucket=a; row 2 is in
    // bucket b, so a claim naming it is a forged claim.
    $request = Request::create('/rows/reorder?filter[bucket][value]=a', 'PATCH', ['keys' => ['1', '2']]);

    expect(fn () => reorderTable()->validateReorder($request))->toThrow(ValidationException::class);
});

it('accepts the same filtered claim once every key really is inside the view', function () {
    // The positive control for the refusal above: bucket=a holds 1, 3 and 5.
    $request = Request::create('/rows/reorder?filter[bucket][value]=a', 'PATCH', ['keys' => ['5', '1', '3']]);

    expect(reorderTable()->validateReorder($request))->toBe(['5', '1', '3']);
});

// ---------------------------------------------------------------------------
// Posture seven: the permute write
// ---------------------------------------------------------------------------

it('permutes the values the claimed rows already hold, rather than assigning 1..N', function () {
    reorderTable()->applyReorder(['3', '1', '5', '2', '4']);

    // The multiset is unchanged; only its assignment moved. v5 would have written
    // 1, 2, 3, 4, 5 here and destroyed the spacing.
    expect(positions())->toBe([1 => 20, 2 => 40, 3 => 10, 4 => 50, 5 => 30]);
});

it('leaves the positions of rows the reader never saw exactly where they were', function () {
    // THE OBSERVABLE PROPERTY of posture seven, asserted against the DATABASE
    // rather than against the visible order. The reader filtered to bucket=a
    // (rows 1, 3, 5 at 10, 30, 50) and reversed them. Rows 2 and 4 were not in
    // the claim, and v5's 1..N would have renumbered 1, 3, 5 to 1, 2, 3 and put
    // them on top of positions nobody moved.
    reorderTable()->applyReorder(['5', '3', '1']);

    expect(positions())->toBe([1 => 50, 2 => 20, 3 => 30, 4 => 40, 5 => 10]);
});

it('hands the largest value to the first row when the sequence runs descending', function () {
    $table = Table::make('rows')
        ->query(SortedRow::query())
        ->reorderable('position', 'desc')
        ->reorderUsing('/rows/reorder')
        ->columns([TextColumn::make('name')]);

    $table->applyReorder(['1', '2', '3']);

    // 10, 20, 30 handed out from the top: the row the reader dragged first holds
    // the largest, which is what makes a descending sequence read in claim order.
    expect(positions())->toBe([1 => 30, 2 => 20, 3 => 10, 4 => 40, 5 => 50]);
});

it('normalises nulls from the table maximum, so the first drag on a fresh column lands', function () {
    SortedRow::query()->update(['position' => null]);

    reorderTable()->applyReorder(['3', '1', '2']);

    $positions = positions();

    // Above every row that already had a value (there are none), in claim order.
    expect([$positions[3], $positions[1], $positions[2]])->toBe([1, 2, 3])
        ->and($positions[4])->toBeNull()
        ->and($positions[5])->toBeNull();
});

it('normalises a null above every row that already holds a value, never onto one', function () {
    // The null must not collide with a row outside the claim. Row 5 holds 50 and
    // is not claimed, so the normalised value has to clear it.
    SortedRow::query()->whereKey(1)->update(['position' => null]);

    reorderTable()->applyReorder(['1', '2']);

    $positions = positions();

    expect($positions[5])->toBe(50)
        ->and(array_unique([$positions[1], $positions[2], $positions[3], $positions[5]]))
        ->toHaveCount(4);
});

it('writes nothing at all when the claimed order is the order already held', function () {
    reorderTable()->applyReorder(['1', '2', '3', '4', '5']);

    expect(positions())->toBe([1 => 10, 2 => 20, 3 => 30, 4 => 40, 5 => 50]);
});

it('drops a row deleted between the claim and the write rather than refusing the rest', function () {
    // A concurrent delete is not a forged claim. The surviving rows still have a
    // well defined order, and refusing would leave them with none.
    $keys = reorderTable()->validateReorder(
        Request::create('/rows/reorder', 'PATCH', ['keys' => ['1', '3', '5']]),
    );

    SortedRow::query()->whereKey(3)->delete();

    reorderTable()->applyReorder($keys);

    expect(positions())->toBe([1 => 10, 2 => 20, 4 => 40, 5 => 50]);
});

// ---------------------------------------------------------------------------
// Author errors, at construction
// ---------------------------------------------------------------------------

it('refuses half a declaration, in either direction', function () {
    app()->instance('request', Request::create('/rows'));

    expect(fn () => Table::make('rows')->query(SortedRow::query())->reorderable('position')
        ->columns([TextColumn::make('name')])->toNode())
        ->toThrow(InvalidArgumentException::class, 'no reorderUsing()');

    expect(fn () => Table::make('rows')->query(SortedRow::query())->reorderUsing('/x')
        ->columns([TextColumn::make('name')])->toNode())
        ->toThrow(InvalidArgumentException::class, 'no reorderable()');
});

it('validates a records() claim but refuses to WRITE one, because there is no column', function () {
    // An array source is a first-class citizen at the boundary, on the ADR-0022
    // D2 precedent that gave records() a real matchingKeys(): the scope check
    // works, so an app persisting its own array order still gets the refusals.
    // What it cannot do is have Oriel write, and that fails loudly rather than
    // returning as though something had been saved.
    $table = Table::make('rows')
        ->records([['_key' => '1', 'name' => 'a'], ['_key' => '2', 'name' => 'b']])
        ->reorderable('position')
        ->reorderUsing('/x')
        ->columns([TextColumn::make('name')]);

    expect($table->validateReorder(Request::create('/x', 'PATCH', ['keys' => ['2', '1']])))->toBe(['2', '1']);

    expect(fn () => $table->validateReorder(Request::create('/x', 'PATCH', ['keys' => ['2', '9']])))
        ->toThrow(ValidationException::class);

    expect(fn () => $table->applyReorder(['2', '1']))
        ->toThrow(LogicException::class, 'no database column');
});

it('refuses a sequence column that is not a plain identifier', function () {
    expect(fn () => Table::make('rows')->reorderable('position; drop table rows'))
        ->toThrow(InvalidArgumentException::class, 'not a plain identifier');
});

it('refuses a direction that is neither asc nor desc', function () {
    expect(fn () => Table::make('rows')->reorderable('position', 'sideways'))
        ->toThrow(InvalidArgumentException::class, 'not one of asc, desc');
});

it('reorders correctly under an active SEARCH, exactly as under a filter', function () {
    // The D5 matrix names search as its own cell, on the same reasoning as
    // filters: it narrows what the reader sees, and the permute write is what
    // makes narrowing safe. Pinned separately because "same reasoning" is an
    // argument, not a test.
    // The term is 'l', not 'a': alpha, bravo, charlie and delta all contain an
    // 'a', so an 'a' search excludes only echo and the refusal below would have
    // had nothing to refuse. Caught by the pin rather than by reading it back.
    app()->instance('request', Request::create('/rows', 'GET', ['search' => 'l']));

    // alpha, charlie and delta match; bravo and echo do not.
    $keys = reorderTable()->validateReorder(
        Request::create('/rows/reorder?search=l', 'PATCH', ['keys' => ['4', '1', '3']]),
    );

    expect($keys)->toBe(['4', '1', '3']);

    // A key the SEARCH excludes is refused exactly as a filtered one is.
    expect(fn () => reorderTable()->validateReorder(
        Request::create('/rows/reorder?search=l', 'PATCH', ['keys' => ['4', '2']]),
    ))->toThrow(ValidationException::class);

    reorderTable()->applyReorder($keys);

    // 10, 30 and 40 permuted across the three matches; bravo and echo untouched.
    expect(positions())->toBe([1 => 30, 2 => 20, 3 => 40, 4 => 10, 5 => 50]);
});

// ---------------------------------------------------------------------------
// ADR-0071 D2's `reorderRecordsTriggerAction()` (built by that record's
// amendment). v5's name and v5's closure arguments; a `ReorderTrigger` carrier
// rather than v5's `Action`, because the toggle is chrome rather than an action
// node and Oriel's Action has no icon surface (ReorderTrigger's own docblock).
// ---------------------------------------------------------------------------

it('draws v5s own icon pair per state, which Oriel did not swap at all before', function () {
    // Nothing is emitted, because the RENDERER owns the default pair. The pin
    // is that an untouched table adds no keys: two unconditional icon keys would
    // have landed in every reorderable table's fixture.
    $props = reorderTable()->toNode()['props'];

    expect($props['reorder'])->not->toHaveKey('icon')
        ->and($props['reorder'])->not->toHaveKey('activeIcon')
        ->and($props['translations']['reorderRecords'])->toBe('Reorder rows')
        ->and($props['translations']['reorderRecordsDone'])->toBe('Done reordering');
});

it('replaces the label in place, because a toggle label is a node-owned translatable default', function () {
    $props = reorderTable()
        ->reorderRecordsTriggerAction(fn (ReorderTrigger $trigger, bool $isReordering): ReorderTrigger => $trigger
            ->label($isReordering ? 'Save the running order' : 'Rearrange chapters'))
        ->toNode()['props'];

    expect($props['translations']['reorderRecords'])->toBe('Rearrange chapters')
        ->and($props['translations']['reorderRecordsDone'])->toBe('Save the running order')
        // The label rides the block it already had a home in, so no new key.
        ->and($props['reorder'])->not->toHaveKey('label');
});

it('emits an icon ONLY for the state whose icon the author actually changed', function () {
    $props = reorderTable()
        ->reorderRecordsTriggerAction(fn (ReorderTrigger $trigger, bool $isReordering): ReorderTrigger => $isReordering
            ? $trigger
            : $trigger->icon('chevrons-up-down'))
        ->toNode()['props'];

    // The suppression and its positive control in one node: the idle state
    // changed and is emitted, the active state did not and is absent.
    expect($props['reorder']['icon'])->toBe('chevrons-up-down')
        ->and($props['reorder'])->not->toHaveKey('activeIcon');
});

it('emits both icons when both change', function () {
    $props = reorderTable()
        ->reorderRecordsTriggerAction(fn (ReorderTrigger $trigger, bool $isReordering): ReorderTrigger => $trigger
            ->icon($isReordering ? 'circle-check' : 'chevrons-up-down'))
        ->toNode()['props'];

    expect($props['reorder']['icon'])->toBe('chevrons-up-down')
        ->and($props['reorder']['activeIcon'])->toBe('circle-check');
});

it('treats a closure that answers null as no customisation at all, as v5s does', function () {
    $props = reorderTable()
        ->reorderRecordsTriggerAction(fn (): ?ReorderTrigger => null)
        ->toNode()['props'];

    expect($props['translations']['reorderRecords'])->toBe('Reorder rows')
        ->and($props['reorder'])->not->toHaveKey('icon');
});

it('refuses anything that is not the trigger it handed over, and names what a toggle can honour', function () {
    $table = reorderTable()
        ->reorderRecordsTriggerAction(fn (): string => 'Rearrange');

    expect(fn () => $table->toNode())
        ->toThrow(InvalidArgumentException::class, 'A reorder toggle can honour a label() and an icon() and nothing else');
});

it('emits no trigger chrome at all on a table that is not reorderable', function () {
    // The positive control for every pin above is reorderTable() itself;
    // this is the other half, and it is why the customiser cannot leak a key
    // onto a table with no toggle to draw.
    $props = Table::make('chapters')
        ->columns([TextColumn::make('title')])
        ->reorderRecordsTriggerAction(fn (ReorderTrigger $trigger): ReorderTrigger => $trigger->icon('chevrons-up-down'))
        ->records([['_key' => '1', 'title' => 'One']])
        ->toNode()['props'];

    expect($props)->not->toHaveKey('reorder')
        ->and($props['translations'] ?? [])->not->toHaveKey('reorderRecords');
});
