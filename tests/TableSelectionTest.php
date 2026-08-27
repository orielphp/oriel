<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * ADR-0040 S1, S2, and T2: selection as its own capability, the per-record
 * selectability predicate, and the two selection flags.
 */
class SelectableUser extends Model
{
    protected $table = 'selectable_users';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('selectable_users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('role');
    });

    SelectableUser::insert([
        ['name' => 'Ada Lovelace', 'role' => 'member'],
        ['name' => 'Grace Hopper', 'role' => 'owner'],
        ['name' => 'Katherine Johnson', 'role' => 'member'],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('selectable_users');
});

function selectableQueryTable(): Table
{
    return Table::make('users')
        ->query(SelectableUser::query())
        ->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('role'),
        ])
        ->filters([
            SelectFilter::make('role')->options(['owner' => 'Owner', 'member' => 'Member']),
        ]);
}

/** @return array<int, array<string, string>> */
function selectableRecords(): array
{
    return [
        ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'member'],
        ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'owner'],
        ['_key' => '3', 'name' => 'Katherine Johnson', 'role' => 'member'],
    ];
}

function selectableRecordsTable(): Table
{
    return Table::make('users')
        ->records(selectableRecords())
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('role'),
        ]);
}

// S1: selection without a bulk action.

it('emits selectable when nothing else makes the checkbox column inferable', function () {
    $props = selectableRecordsTable()->selectable()->toNode()['props'];

    expect($props)->toHaveKey('selectable')
        ->and($props['selectable'])->toBeTrue();
});

it('omits selectable when a bulk action already implies the checkbox column', function () {
    $props = selectableRecordsTable()
        ->toolbarActions([BulkAction::make('Archive')->action('/archive')])
        ->toNode()['props'];

    // The positive control for the omission: selection IS on, proven by the
    // translation cluster only a selectable table carries.
    expect($props)->not->toHaveKey('selectable')
        ->and($props['translations'])->toHaveKey('selectRow');
});

it('carries the selection translations for a table with no bulk action, minus the menu label', function () {
    $translations = selectableRecordsTable()->selectable()->toNode()['props']['translations'];

    expect($translations)->toHaveKeys(['selectedCount', 'clearSelection', 'selectRow', 'selectPage', 'selectAllMatching', 'allSelected'])
        ->and($translations)->not->toHaveKey('bulkActions');
});

it('carries no selection translations at all when selection is off', function () {
    $translations = selectableRecordsTable()->toNode()['props']['translations'] ?? [];

    expect($translations)->not->toHaveKey('selectRow');
});

it('refuses a bulk action the reader could never reach', function () {
    expect(fn () => selectableRecordsTable()
        ->selectable(false)
        ->toolbarActions([BulkAction::make('Archive')->action('/archive')])
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'never be reachable');
});

it('lets a plain action carry the selection envelope', function () {
    $node = Action::make('Archive selected')->action('/archive')->accessSelectedRecords()->toNode();

    expect($node['props']['accessesSelectedRecords'])->toBeTrue();
});

it('omits the selection-access flag when it is not asked for', function () {
    expect(Action::make('Archive')->action('/archive')->toNode()['props'])
        ->not->toHaveKey('accessesSelectedRecords');
});

it('refuses a selection on an action that navigates', function () {
    expect(fn () => Action::make('Archive')->url('/archive')->accessSelectedRecords())
        ->toThrow(InvalidArgumentException::class, 'navigation cannot carry a selection');

    expect(fn () => Action::make('Archive')->accessSelectedRecords()->toNode())
        ->toThrow(InvalidArgumentException::class, 'needs action()');
});

it('refuses the redundant selection flag on a bulk action', function () {
    expect(fn () => BulkAction::make('Archive')->action('/archive')->accessSelectedRecords())
        ->toThrow(InvalidArgumentException::class, 'already carries the selection');
});

// T2: the two selection flags.

it('emits selectCurrentPageOnly only when the table declines the cross-page offer', function () {
    expect(selectableRecordsTable()->selectable()->selectCurrentPageOnly()->toNode()['props'])
        ->toHaveKey('selectCurrentPageOnly');

    expect(selectableRecordsTable()->selectable()->toNode()['props'])
        ->not->toHaveKey('selectCurrentPageOnly');
});

it('emits deselectRecordsAfterCompletion on a bulk action, and omits it by default', function () {
    expect(BulkAction::make('Archive')->action('/archive')->deselectRecordsAfterCompletion()->toNode()['props'])
        ->toHaveKey('deselectRecordsAfterCompletion');

    expect(BulkAction::make('Archive')->action('/archive')->toNode()['props'])
        ->not->toHaveKey('deselectRecordsAfterCompletion');
});

it('emits keepSelectionWhenFiltered only when the table opts out of dropping the selection', function () {
    // Positive on the wire although the setter is negative: Vue coerces an absent
    // boolean defineProps prop to false, so a false-valued prop would read as an
    // opt-out on every table that never asked for one.
    expect(selectableRecordsTable()->selectable()->deselectAllRecordsWhenFiltered(false)->toNode()['props'])
        ->toHaveKey('keepSelectionWhenFiltered', true);

    // The positive control for the omission: the default behaviour is v5's, and
    // canonical minimisation keeps it off the wire.
    expect(selectableRecordsTable()->selectable()->toNode()['props'])
        ->not->toHaveKey('keepSelectionWhenFiltered');

    expect(selectableRecordsTable()->selectable()->deselectAllRecordsWhenFiltered()->toNode()['props'])
        ->not->toHaveKey('keepSelectionWhenFiltered');
});

it('refuses the filter opt-out on a table with no selection to preserve', function () {
    expect(fn () => selectableRecordsTable()->deselectAllRecordsWhenFiltered(false)->toNode())
        ->toThrow(InvalidArgumentException::class, 'no selection');
});

it('refuses deselection on an action with no selection to clear', function () {
    expect(fn () => Action::make('Archive')->action('/archive')->deselectRecordsAfterCompletion()->toNode())
        ->toThrow(InvalidArgumentException::class, 'carries a selection');
});

// S2: the reserved row key, and the widened ADR-0011 D3 whitelist.

it('marks only the rows the predicate refuses, and stays silent on the rest', function () {
    $rows = selectableRecordsTable()
        ->selectable()
        ->checkIfRecordIsSelectableUsing(fn (array $record): bool => $record['role'] !== 'owner')
        ->toNode()['props']['rows'];

    expect($rows[0])->not->toHaveKey('_selectable')
        ->and($rows[1]['_selectable'])->toBeFalse()
        ->and($rows[2])->not->toHaveKey('_selectable');
});

it('emits no reserved selectability key at all without a predicate', function () {
    $rows = selectableRecordsTable()->selectable()->toNode()['props']['rows'];

    foreach ($rows as $row) {
        expect($row)->not->toHaveKey('_selectable');
    }
});

it('widens the reserved row keys to exactly _key, _url, _selectable and _class', function () {
    $rows = selectableRecordsTable()
        ->selectable()
        ->recordUrl(fn (array $record): string => '/users/'.$record['_key'])
        ->checkIfRecordIsSelectableUsing(fn (array $record): bool => $record['role'] !== 'owner')
        ->recordClasses(fn (array $record): string => 'role-'.$record['role'])
        ->toNode()['props']['rows'];

    $reserved = [];

    foreach ($rows as $row) {
        foreach (array_keys($row) as $key) {
            if (str_starts_with((string) $key, '_')) {
                $reserved[$key] = true;
            }
        }
    }

    // The ADR-0011 D3 whitelist. Widened by ADR-0071 with `_class`, which is
    // the first reserved key whose value is author-authored TEXT rather than a
    // key, a url or a boolean.
    expect(array_keys($reserved))->toEqualCanonicalizing(['_key', '_url', '_selectable', '_class']);
});

it('evaluates the predicate against a model on the query path', function () {
    $rows = selectableQueryTable()
        ->selectable()
        ->checkIfRecordIsSelectableUsing(fn (SelectableUser $user): bool => $user->role !== 'owner')
        ->toNode()['props']['rows'];

    $refused = array_values(array_filter($rows, fn (array $row): bool => array_key_exists('_selectable', $row)));

    expect($refused)->toHaveCount(1)
        ->and($refused[0]['name'])->toBe('Grace Hopper');
});

// S2: the load-bearing half. Render equals resolution.

it('keeps an unselectable record out of a mode=all resolution on the query path', function () {
    $request = Request::create('/users');

    $all = selectableQueryTable()->matchingKeys($request);

    $selectableOnly = selectableQueryTable()
        ->checkIfRecordIsSelectableUsing(fn (SelectableUser $user): bool => $user->role !== 'owner')
        ->matchingKeys($request);

    $owner = (string) SelectableUser::where('role', 'owner')->value('id');
    $member = (string) SelectableUser::where('name', 'Ada Lovelace')->value('id');

    // The suppression, and its positive control: the owner leaves the resolved
    // set, and a selectable member is still in it (doctrine, 2026-07-26).
    expect($all)->toContain($owner)
        ->and($selectableOnly)->not->toContain($owner)
        ->and($selectableOnly)->toContain($member);
});

it('keeps an unselectable record out of a mode=all resolution on the array path', function () {
    $request = Request::create('/users');

    $all = selectableRecordsTable()->matchingKeys($request);

    $selectableOnly = selectableRecordsTable()
        ->checkIfRecordIsSelectableUsing(fn (array $record): bool => $record['role'] !== 'owner')
        ->matchingKeys($request);

    expect($all)->toContain('2')
        ->and($selectableOnly)->not->toContain('2')
        ->and($selectableOnly)->toContain('1', '3');
});

it('reports an honest count once the predicate has excluded a record', function () {
    $request = Request::create('/users');

    expect(selectableQueryTable()->matchingKeys($request))->toHaveCount(3)
        ->and(selectableQueryTable()
            ->checkIfRecordIsSelectableUsing(fn (SelectableUser $user): bool => $user->role !== 'owner')
            ->matchingKeys($request))->toHaveCount(2);
});

it('applies the predicate on top of the search and filters, not instead of them', function () {
    $request = Request::create('/users', 'GET', ['filter' => ['role' => ['value' => 'member']]]);

    $keys = selectableQueryTable()
        ->checkIfRecordIsSelectableUsing(fn (SelectableUser $user): bool => $user->name !== 'Ada Lovelace')
        ->matchingKeys($request);

    // Two members match the filter; the predicate removes one of them, leaving
    // Katherine, and the owner was never in the filtered set to begin with.
    expect($keys)->toHaveCount(1)
        ->and(SelectableUser::find((int) $keys[0])->name)->toBe('Katherine Johnson');
});

it('refuses filteredQuery on a table that declares a selectability predicate', function () {
    $request = Request::create('/users');

    $table = selectableQueryTable()
        ->checkIfRecordIsSelectableUsing(fn (SelectableUser $user): bool => $user->role !== 'owner');

    // A PHP predicate cannot ride an Eloquent builder, so this builder would see
    // every matching record. ADR-0040 S2 recorded that as a caveat and left the
    // call answering; the ADR-0041 amendment makes it refuse, because a silently
    // wider set on a write path is a correctness trap rather than a caveat.
    expect(fn () => $table->filteredQuery($request))
        ->toThrow(LogicException::class, 'checkIfRecordIsSelectableUsing()');
});

it('answers filteredQuery unchanged where no predicate is declared', function () {
    // The positive control for the refusal above: the guard is what changed, not
    // the query, so the streaming path still answers for every other table.
    expect(selectableQueryTable()->filteredQuery(Request::create('/users'))?->count())->toBe(3);
});

it('resolves matchingKeys through the internal path the guard does not block', function () {
    $keys = selectableQueryTable()
        ->checkIfRecordIsSelectableUsing(fn (SelectableUser $user): bool => $user->role !== 'owner')
        ->matchingKeys(Request::create('/users'));

    expect($keys)->toHaveCount(2);
});
