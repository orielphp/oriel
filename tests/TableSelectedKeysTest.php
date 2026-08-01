<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * ADR-0050 D1: `Table::selectedKeys()` resolves a request's selection envelope
 * in BOTH ADR-0022 modes, gated by existence, the search, the filters and the
 * ADR-0040 S2 selectability predicate.
 *
 * The interesting half is explicit mode. Before this existed, every application
 * resolved the all-mode branch through `matchingKeys()` (so it got all four
 * gates) and the explicit branch by trusting the posted list (so it got none of
 * them beyond an `exists:` rule). These tests hold both branches to the same
 * standard, and the pairs below are deliberately written so an implementation
 * that trusted the claimed list would pass the all-mode test and fail its
 * explicit twin.
 *
 * Filament v5 resolves the same question in `getSelectedTableRecordsQuery()`:
 * `whereKey($selected)` or `whereKeyNot($deselected)` over the base table query
 * (`tables/src/Concerns/HasBulkActions.php:301-306`), then
 * `filterTableQuery($query)` — filters AND search, `Concerns/HasRecords.php:38-42`
 * — but only `if ($table->shouldDeselectAllRecordsWhenFiltered())`
 * (`HasBulkActions.php:323-325`, the flag defaulting to true at
 * `Table/Concerns/HasFilters.php:42`), plus the selectability filter after
 * hydration in both branches (`HasBulkActions.php:288-292`). All verified at
 * v5.7.5. So Oriel matches v5 here rather than diverging, including the
 * conditional: the last test below pins the flag's effect in both modes.
 */
class SelectableProject extends Model
{
    protected $table = 'selectable_projects';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('selectable_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status');
        $table->boolean('locked')->default(false);
    });

    SelectableProject::insert([
        ['name' => 'Apollo', 'status' => 'active', 'locked' => false],
        ['name' => 'Borealis', 'status' => 'archived', 'locked' => false],
        ['name' => 'Cassini', 'status' => 'active', 'locked' => false],
        ['name' => 'Dragonfly', 'status' => 'active', 'locked' => true],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('selectable_projects');
});

function selectableTable(bool $withPredicate = false): Table
{
    $table = Table::make('projects')
        ->query(SelectableProject::query())
        ->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('status'),
        ])
        ->filters([
            SelectFilter::make('status')->options(['active' => 'Active', 'archived' => 'Archived']),
        ])
        ->toolbarActions([
            BulkAction::make('Archive selected')->action('/projects/archive'),
        ]);

    return $withPredicate
        ? $table->checkIfRecordIsSelectableUsing(fn (SelectableProject $project): bool => ! $project->locked)
        : $table;
}

/**
 * The ADR-0050 prefill GET: the envelope rides the QUERY STRING beside the
 * table's own state, which is the whole of D1.
 */
function prefillGet(string $query): Request
{
    return Request::create('/projects/archive/prefill?'.$query, 'GET');
}

/**
 * The same envelope on the bulk POST, whose body carries it. One resolution
 * call answers both, because it reads through input().
 *
 * @param  array<string, mixed>  $body
 */
function selectionPost(array $body, string $query = ''): Request
{
    return Request::create('/projects/archive'.($query === '' ? '' : '?'.$query), 'POST', $body);
}

it('resolves an explicit list from the prefill GET query string', function () {
    expect(selectableTable()->selectedKeys(prefillGet('mode=explicit&records[]=1&records[]=3')))
        ->toBe(['1', '3']);
});

it('resolves the except-list from the prefill GET query string', function () {
    expect(selectableTable()->selectedKeys(prefillGet('mode=all&deselected[]=2')))
        ->toBe(['1', '3', '4']);
});

it('answers a POST body identically, so one call serves both transports', function () {
    expect(selectableTable()->selectedKeys(selectionPost(['mode' => 'all', 'deselected' => ['2']])))
        ->toBe(['1', '3', '4']);
});

// The four gates, each asserted in BOTH modes. The explicit twin is the one that
// would pass on a client-trusting implementation, so it is never omitted.
it('drops a key whose record does not exist, in either mode', function () {
    $explicit = selectableTable()->selectedKeys(prefillGet('mode=explicit&records[]=1&records[]=99'));
    $all = selectableTable()->selectedKeys(prefillGet('mode=all&deselected[]=99'));

    expect($explicit)->toBe(['1'])
        ->and($all)->toBe(['1', '2', '3', '4']);
});

it('drops a key outside the current filter, in either mode', function () {
    $explicit = selectableTable()->selectedKeys(prefillGet('filter[status][value]=active&mode=explicit&records[]=1&records[]=2'));
    $all = selectableTable()->selectedKeys(prefillGet('filter[status][value]=active&mode=all'));

    expect($explicit)->toBe(['1'])
        ->and($all)->toBe(['1', '3', '4']);
});

it('drops a key outside the current search, in either mode', function () {
    $explicit = selectableTable()->selectedKeys(prefillGet('search=Apollo&mode=explicit&records[]=1&records[]=3'));
    $all = selectableTable()->selectedKeys(prefillGet('search=Apollo&mode=all'));

    expect($explicit)->toBe(['1'])
        ->and($all)->toBe(['1']);
});

it('drops a key the selectability predicate refuses, in either mode', function () {
    $explicit = selectableTable(withPredicate: true)->selectedKeys(prefillGet('mode=explicit&records[]=1&records[]=4'));
    $all = selectableTable(withPredicate: true)->selectedKeys(prefillGet('mode=all'));

    expect($explicit)->toBe(['1'])
        ->and($all)->toBe(['1', '2', '3']);
});

it('preserves the claimed order and drops duplicates', function () {
    expect(selectableTable()->selectedKeys(prefillGet('mode=explicit&records[]=3&records[]=1&records[]=3')))
        ->toBe(['3', '1']);
});

it('reads a missing or malformed mode as explicit, the narrower set', function () {
    expect(selectableTable()->selectedKeys(prefillGet('records[]=1')))
        ->toBe(['1'])
        ->and(selectableTable()->selectedKeys(prefillGet('mode=everything&records[]=1')))
        ->toBe(['1'])
        ->and(selectableTable()->selectedKeys(prefillGet('mode=all&deselected=oops')))
        ->toBe(['1', '2', '3', '4']);
});

it('resolves an empty explicit list to nothing rather than to everything', function () {
    expect(selectableTable()->selectedKeys(prefillGet('mode=explicit')))->toBe([]);
});

// ADR-0050 D2: Oriel owns no merge. The contract is that the endpoint decides
// and an OMITTED key falls through to the field default, which is what makes
// "these records disagree" expressible at all. This asserts the resolution half
// the contract rests on: the values the endpoint would read are the values of
// exactly the selected records, so a common-value computation over them is
// correct by construction. The client-side half (an omitted key rendering the
// field default) is pinned in the renderer and browser layers.
it('resolves to exactly the records a differing-values prefill would read', function () {
    $keys = selectableTable()->selectedKeys(prefillGet('mode=all&deselected[]=1'));

    $statuses = SelectableProject::whereKey($keys)->pluck('status')->unique()->values()->all();

    expect($keys)->toBe(['2', '3', '4'])
        ->and($statuses)->toBe(['archived', 'active']);
});

// The conditional gate. deselectAllRecordsWhenFiltered(false) tells the CLIENT
// to keep its selection across a filter change, so on such a table the reader
// legitimately holds keys outside the current filter and resolution must not
// re-gate them, or the flag would be a lie: the banner would count forty while
// the server resolved three. v5 makes the identical choice at the identical
// place. The pair is written so the DEFAULT case still drops the out-of-filter
// key, which is the positive control for the suppression.
it('keeps a key outside the filter when the table keeps its selection when filtered', function () {
    $keeping = selectableTable()->deselectAllRecordsWhenFiltered(false);
    $default = selectableTable();

    $query = 'filter[status][value]=active&mode=explicit&records[]=1&records[]=2';

    expect($keeping->selectedKeys(prefillGet($query)))->toBe(['1', '2'])
        ->and($default->selectedKeys(prefillGet($query)))->toBe(['1']);
});

it('resolves the except-list outside the filter too when the selection is kept', function () {
    $keeping = selectableTable()->deselectAllRecordsWhenFiltered(false);
    $default = selectableTable();

    $query = 'filter[status][value]=active&mode=all&deselected[]=1';

    expect($keeping->selectedKeys(prefillGet($query)))->toBe(['2', '3', '4'])
        ->and($default->selectedKeys(prefillGet($query)))->toBe(['3', '4']);
});

it('still applies the selectability predicate when the selection is kept when filtered', function () {
    $keeping = selectableTable(withPredicate: true)->deselectAllRecordsWhenFiltered(false);

    expect($keeping->selectedKeys(prefillGet('mode=all')))->toBe(['1', '2', '3'])
        ->and($keeping->selectedKeys(prefillGet('mode=explicit&records[]=1&records[]=4')))->toBe(['1']);
});

it('resolves against a records() source through the same three gates', function () {
    $table = Table::make('projects')
        ->columns([TextColumn::make('name')->searchable()])
        ->records([
            ['_key' => 'a', 'name' => 'Apollo'],
            ['_key' => 'b', 'name' => 'Borealis'],
        ])
        ->toolbarActions([BulkAction::make('Archive selected')->action('/projects/archive')]);

    expect($table->selectedKeys(prefillGet('mode=explicit&records[]=a&records[]=zz')))
        ->toBe(['a'])
        ->and($table->selectedKeys(prefillGet('search=Apollo&mode=all')))
        ->toBe(['a']);
});
