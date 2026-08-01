<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * ADR-0026 D4, executing the design its 2026-07-27 amendment recorded: after a
 * bulk action the SERVER computes which of the submitted keys survive, and the
 * survivors ride a table-scoped prop.
 *
 * Filament v5 does none of this, verified at v5.7.3: nothing prunes a held
 * selection, so a deleted record's key stays selected indefinitely. Parity is
 * the floor.
 */
class ReconcilableUser extends Model
{
    protected $table = 'reconcilable_users';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('reconcilable_users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('role');
    });

    ReconcilableUser::insert([
        ['name' => 'Ada Lovelace', 'role' => 'member'],
        ['name' => 'Grace Hopper', 'role' => 'owner'],
        ['name' => 'Katherine Johnson', 'role' => 'member'],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('reconcilable_users');
});

function reconcilableTable(): Table
{
    return Table::make('users')
        ->query(ReconcilableUser::query())
        ->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('role'),
        ])
        ->filters([
            SelectFilter::make('role')->options(['owner' => 'Owner', 'member' => 'Member']),
        ])
        ->toolbarActions([
            BulkAction::make('Deactivate selected')->action('/users/deactivate'),
        ]);
}

/**
 * A bulk-action POST carrying the ADR-0022 D5 envelope, with the table's own
 * query string riding along exactly as the client sends it.
 *
 * @param  array<string, mixed>  $body
 */
function bulkPost(array $body, string $query = ''): Request
{
    $request = Request::create('/users/deactivate'.($query === '' ? '' : '?'.$query), 'POST', $body);
    $request->setLaravelSession(new Store('reconciliation-test', new ArraySessionHandler(60)));

    return $request;
}

/** @return array<string, mixed> */
function reconciledProps(Table $table): array
{
    /** @var array<string, mixed> $props */
    $props = $table->toNode()['props'];

    return $props;
}

it('keeps a key whose record still exists, still matches and is still selectable', function () {
    $reconciled = reconcilableTable()->reconcileSelection(bulkPost([
        'mode' => 'explicit',
        'records' => ['1', '2', '3'],
    ]));

    expect($reconciled)->toBe(['mode' => 'explicit', 'records' => ['1', '2', '3']]);
});

it('drops a key whose record no longer exists, which is the bulk-delete case', function () {
    ReconcilableUser::whereKey([1, 3])->delete();

    $reconciled = reconcilableTable()->reconcileSelection(bulkPost([
        'mode' => 'explicit',
        'records' => ['1', '2', '3'],
    ]));

    expect($reconciled['records'])->toBe(['2']);
});

it('drops a key the ACTION moved out of the current filter, which is the D4 wrinkle itself', function () {
    // The reader is filtered to members and deactivates two of them by
    // changing their role. Both still exist; neither is in the matching set
    // any more, so neither can be selected on this table as it now stands.
    ReconcilableUser::whereKey([1, 3])->update(['role' => 'owner']);

    $reconciled = reconcilableTable()->reconcileSelection(bulkPost(
        ['mode' => 'explicit', 'records' => ['1', '3']],
        'filter[role][value]=member',
    ));

    expect($reconciled['records'])->toBe([]);

    // The positive control: the identical submission with no filter keeps
    // both, so the empty result above is the filter gate and not a broken
    // resolution.
    $unfiltered = reconcilableTable()->reconcileSelection(bulkPost([
        'mode' => 'explicit',
        'records' => ['1', '3'],
    ]));

    expect($unfiltered['records'])->toBe(['1', '3']);
});

it('drops a key the action made non-selectable (ADR-0040 S2)', function () {
    ReconcilableUser::whereKey(1)->update(['role' => 'owner']);

    $table = reconcilableTable()
        ->checkIfRecordIsSelectableUsing(fn (ReconcilableUser $record): bool => $record->role !== 'owner');

    $reconciled = $table->reconcileSelection(bulkPost([
        'mode' => 'explicit',
        'records' => ['1', '3'],
    ]));

    expect($reconciled['records'])->toBe(['3']);
});

it('drops a key the SEARCH no longer reaches', function () {
    $reconciled = reconcilableTable()->reconcileSelection(bulkPost(
        ['mode' => 'explicit', 'records' => ['1', '2']],
        'search=Lovelace',
    ));

    expect($reconciled['records'])->toBe(['1']);
});

it('returns the survivors in the order they were submitted, deduplicated', function () {
    $reconciled = reconcilableTable()->reconcileSelection(bulkPost([
        'mode' => 'explicit',
        'records' => ['3', '1', '3', '2'],
    ]));

    expect($reconciled['records'])->toBe(['3', '1', '2']);
});

it('prunes the deselected list in all mode rather than clearing the selection (S1b)', function () {
    // The except-list holds one key that still matches and one the action
    // deleted. The second can never be re-included, so it goes; the mode
    // itself survives, because an all-mode selection still means something.
    ReconcilableUser::whereKey(3)->delete();

    $reconciled = reconcilableTable()->reconcileSelection(bulkPost([
        'mode' => 'all',
        'deselected' => ['2', '3'],
    ]));

    expect($reconciled)->toBe(['mode' => 'all', 'deselected' => ['2']]);
});

it('reads nothing from the records key while in all mode, and nothing from deselected while explicit', function () {
    $all = reconcilableTable()->reconcileSelection(bulkPost([
        'mode' => 'all',
        'deselected' => ['2'],
        'records' => ['1', '3'],
    ]));

    expect($all)->toBe(['mode' => 'all', 'deselected' => ['2']]);

    $explicit = reconcilableTable()->reconcileSelection(bulkPost([
        'mode' => 'explicit',
        'records' => ['1'],
        'deselected' => ['2', '3'],
    ]));

    expect($explicit)->toBe(['mode' => 'explicit', 'records' => ['1']]);
});

it('answers an empty submission with an empty survivor set rather than everything', function () {
    $reconciled = reconcilableTable()->reconcileSelection(bulkPost([
        'mode' => 'explicit',
        'records' => [],
    ]));

    expect($reconciled)->toBe(['mode' => 'explicit', 'records' => []]);
});

it('reconciles a records() table through the same array path matchingKeys uses', function () {
    $table = Table::make('users')
        ->columns([TextColumn::make('name'), TextColumn::make('role')])
        ->filters([SelectFilter::make('role')->options(['owner' => 'Owner', 'member' => 'Member'])])
        ->toolbarActions([BulkAction::make('Deactivate selected')->action('/users/deactivate')])
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'member'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'owner'],
        ]);

    $reconciled = $table->reconcileSelection(bulkPost(
        ['mode' => 'explicit', 'records' => ['1', '2', '9']],
        'filter[role][value]=member',
    ));

    expect($reconciled['records'])->toBe(['1']);
});

it('emits the survivors on the table node, even when the survivor set is EMPTY', function () {
    // The exception to canonical minimisation, and the whole point of it: a
    // bulk delete of the entire selection must be able to say "replace what you
    // hold with nothing", which an omitted key cannot say.
    ReconcilableUser::query()->delete();

    $table = reconcilableTable();
    $table->reconcileSelection(bulkPost(['mode' => 'explicit', 'records' => ['1', '2']]));

    expect(reconciledProps($table)['reconciledSelection'])->toBe([
        'mode' => 'explicit',
        'records' => [],
    ]);
});

it('emits nothing at all when the handler never reconciled, which is the short-circuit', function () {
    // A handler whose action declares deselectRecordsAfterCompletion() does not
    // call reconcileSelection(), because the client clears on its own success
    // branch. Not calling it is what makes the absence a property rather than
    // advice, and the test above is its positive control.
    expect(reconciledProps(reconcilableTable()))->not->toHaveKey('reconciledSelection');
});

it('flashes the survivors under a key namespaced by the table id', function () {
    $request = bulkPost(['mode' => 'explicit', 'records' => ['1']]);

    reconcilableTable()->reconcileSelection($request);

    expect($request->session()->get('oriel.selection.users'))
        ->toBe(['mode' => 'explicit', 'records' => ['1']])
        ->and($request->session()->get('oriel.selection.projects'))->toBeNull();
});

it('picks the survivors back up off the flash on the render that follows the redirect', function () {
    $handlerRequest = bulkPost(['mode' => 'explicit', 'records' => ['1', '2']]);
    reconcilableTable()->reconcileSelection($handlerRequest);

    // The render after the 302 is a different request and a different Table
    // object; the session is the only thing they share.
    $renderRequest = Request::create('/users');
    $renderRequest->setLaravelSession($handlerRequest->session());
    app()->instance('request', $renderRequest);

    expect(reconciledProps(reconcilableTable())['reconciledSelection'])
        ->toBe(['mode' => 'explicit', 'records' => ['1', '2']]);
});

it('does not let one table pick up another table\'s survivors', function () {
    $handlerRequest = bulkPost(['mode' => 'explicit', 'records' => ['1']]);
    reconcilableTable()->reconcileSelection($handlerRequest);

    $renderRequest = Request::create('/projects');
    $renderRequest->setLaravelSession($handlerRequest->session());
    app()->instance('request', $renderRequest);

    $other = Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->toolbarActions([BulkAction::make('Archive')->action('/projects/archive')])
        ->records([['_key' => '1', 'name' => 'Wire protocol']]);

    expect(reconciledProps($other))->not->toHaveKey('reconciledSelection');
});

it('reconciles without a session, for a handler that has none to flash to', function () {
    $request = Request::create('/users/deactivate', 'POST', ['mode' => 'explicit', 'records' => ['1']]);

    expect($request->hasSession())->toBeFalse();

    $table = reconcilableTable();

    expect($table->reconcileSelection($request)['records'])->toBe(['1'])
        ->and(reconciledProps($table)['reconciledSelection'])->toBe([
            'mode' => 'explicit',
            'records' => ['1'],
        ]);
});
