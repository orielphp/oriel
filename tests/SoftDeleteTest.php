<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Actions\BulkProcessingReport;
use Oriel\Oriel\Actions\BulkProcessingStatus;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteBulkAction;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\TrashedFilter;

/**
 * ADR-0080: the soft-delete cluster. The trashed filter, per-record row-action
 * visibility riding the fifth reserved row key, and the three row presets.
 */
class SdProject extends Model
{
    use SoftDeletes;

    protected $table = 'sd_projects';

    protected $guarded = [];

    public $timestamps = false;
}

/** The positive control for every "this model soft-deletes" assertion. */
class SdPlainProject extends Model
{
    protected $table = 'sd_plain_projects';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('sd_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->softDeletes();
    });

    Schema::create('sd_plain_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    // TWO live and ONE trashed, so with / only / without all return DIFFERENT
    // sets. Staging where two of them agree would pass just as happily on a
    // filter that had lost the difference between them.
    SdProject::insert([
        ['name' => 'Apollo', 'deleted_at' => null],
        ['name' => 'Borealis', 'deleted_at' => null],
        ['name' => 'Cygnus', 'deleted_at' => '2026-09-01 00:00:00'],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('sd_projects');
    Schema::dropIfExists('sd_plain_projects');
});

/**
 * The rows a table serializes under one query string.
 *
 * The request is bound into the CONTAINER rather than passed, because
 * `toNode()` takes no arguments and reads `request()` itself. Passing one is
 * silently ignored by PHP, which is exactly how a first draft of this file read
 * the blank branch three times and called it three states.
 *
 * @return list<string>
 */
function sdNames(Table $table, string $query = ''): array
{
    app()->instance('request', Request::create('/projects'.($query === '' ? '' : '?'.$query)));

    return array_map(static fn (array $row): string => $row['name'], $table->toNode()['props']['rows']);
}

/** @return array<string, array<string, mixed>> The serialized rows, keyed by name. */
function sdRows(Table $table, string $query = ''): array
{
    app()->instance('request', Request::create('/projects'.($query === '' ? '' : '?'.$query)));

    $rows = [];

    foreach ($table->toNode()['props']['rows'] as $row) {
        $rows[$row['name']] = $row;
    }

    return $rows;
}

function sdTable(): Table
{
    return Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->query(SdProject::query())
        ->filters([TrashedFilter::make()])
        ->defaultSort('name');
}

// --- The filter's three states ------------------------------------------

it('scopes to live records when the reader has touched nothing, because blank is a real branch', function () {
    // The whole point of appliesWhenAbsent(): a table that merely DECLARES the
    // filter is already scoped, so adding it to an existing table does not
    // start leaking trashed rows until someone opens the dropdown.
    expect(sdNames(sdTable()))->toBe(['Apollo', 'Borealis']);
});

it('shows every record with the filter true and only trashed ones with it false', function () {
    expect(sdNames(sdTable(), 'filter[trashed][value]=1'))
        ->toBe(['Apollo', 'Borealis', 'Cygnus'])
        ->and(sdNames(sdTable(), 'filter[trashed][value]=0'))
        ->toBe(['Cygnus']);
});

it('carries v5 wording on all four of the filter strings', function () {
    $filter = TrashedFilter::make()->toArray();

    expect($filter)->toMatchArray([
        'name' => 'trashed',
        'type' => 'ternary',
        'label' => 'Deleted records',
        'trueLabel' => 'With deleted records',
        'falseLabel' => 'Only deleted records',
        'placeholder' => 'Without deleted records',
    ]);
});

// ADR-0097 D2: v5's trashed chip is the bare true or false label, with no
// filter-label prefix, and it follows a relabelled filter.
it('draws the trashed chip as its bare label, and follows a relabel', function () {
    $chip = function (Table $table, string $query): ?array {
        app()->instance('request', Request::create('/projects?'.$query));

        return $table->toNode()['props']['filters'][0]['indicators'] ?? null;
    };

    expect($chip(sdTable(), 'filter[trashed][value]=1'))->toBe([['label' => 'With deleted records']])
        ->and($chip(sdTable(), 'filter[trashed][value]=0'))->toBe([['label' => 'Only deleted records']])
        ->and($chip(sdTable(), ''))->toBeNull();

    $relabelled = sdTable()->filters([TrashedFilter::make()->trueLabel('Including archived')]);

    expect($chip($relabelled, 'filter[trashed][value]=1'))->toBe([['label' => 'Including archived']]);
});

it('refuses loudly on a model that does not soft-delete, naming the model and the trait', function () {
    $table = Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->query(SdPlainProject::query())
        ->filters([TrashedFilter::make()]);

    expect(static fn (): array => sdNames($table, 'filter[trashed][value]=0'))
        ->toThrow(InvalidArgumentException::class, 'does not use the SoftDeletes trait');
});

// --- Per-record row action visibility (D1) ------------------------------

it('hides restore and force delete on a live row and delete on a trashed one', function () {
    $rows = sdRows(
        sdTable()->recordActions([
            RestoreAction::make()->action('/projects/{key}/restore'),
            ForceDeleteAction::make()->action('/projects/{key}/force'),
            DeleteAction::make()->action('/projects/{key}'),
        ]),
        'filter[trashed][value]=1',
    );

    // Both directions in one assertion, which is the doctrine's positive
    // control: a live row hides exactly the two trash-only actions and KEEPS
    // delete, and the trashed row is its exact mirror.
    expect($rows['Apollo']['_hiddenActions'])->toBe(['restore', 'forceDelete'])
        ->and($rows['Cygnus']['_hiddenActions'])->toBe(['delete']);
});

it('spends no wire key at all when no action asks a per-record question', function () {
    $rows = sdRows(sdTable()->recordActions([Action::make('View')->url('/projects/{key}')]));

    foreach ($rows as $row) {
        expect($row)->not->toHaveKey('_hiddenActions');
    }
});

it('emits the reserved key on a records() table too, not only a query() one', function () {
    $node = Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->records([
            ['_key' => '1', 'name' => 'Apollo', 'deleted_at' => null],
            ['_key' => '2', 'name' => 'Cygnus', 'deleted_at' => '2026-09-01 00:00:00'],
        ])
        ->recordActions([RestoreAction::make()->action('/projects/{key}/restore')])
        ->toNode();

    expect($node['props']['rows'][0]['_hiddenActions'])->toBe(['restore'])
        ->and($node['props']['rows'][1])->not->toHaveKey('_hiddenActions');
});

// --- The addressability guards (D1a) ------------------------------------

it('refuses a per-record row action that carries no key, because a row could not name it', function () {
    Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->recordActions([
            Action::make('Restore')->action('/projects/{key}/restore')
                ->visibleForRecord(static fn (): bool => true),
        ]);
})->throws(InvalidArgumentException::class, 'must carry key()');

it('refuses two row actions sharing a key, because a row could not say which it hides', function () {
    Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->recordActions([
            RestoreAction::make()->action('/projects/{key}/restore'),
            RestoreAction::make()->action('/projects/{key}/undelete'),
        ]);
})->throws(InvalidArgumentException::class, 'share the key "restore"');

it('leaves a key optional on an action that asks no per-record question', function () {
    $node = Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Apollo']])
        ->recordActions([Action::make('View')->url('/projects/{key}')])
        ->toNode();

    expect($node['props']['recordActions'][0])->not->toHaveKey('key');
});

// --- The group collapse (D1, the renderer's empty-dropdown edge) ---------

it('hides a whole group for a row when every one of its children is hidden there', function () {
    $node = Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->records([
            ['_key' => '1', 'name' => 'Apollo', 'deleted_at' => null],
            ['_key' => '2', 'name' => 'Cygnus', 'deleted_at' => '2026-09-01 00:00:00'],
        ])
        ->recordActions([
            ActionGroup::make([
                RestoreAction::make()->action('/projects/{key}/restore'),
                ForceDeleteAction::make()->action('/projects/{key}/force'),
            ])->key('trash'),
        ])
        ->toNode();

    // Apollo is live, so BOTH children are hidden and the group would otherwise
    // draw a live trigger onto an empty menu. Cygnus is the positive control:
    // its children are visible, so the group is not hidden there.
    expect($node['props']['rows'][0]['_hiddenActions'])->toBe(['trash'])
        ->and($node['props']['rows'][1])->not->toHaveKey('_hiddenActions');
});

it('keeps a group visible for a row where at least one child survives', function () {
    $node = Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Apollo', 'deleted_at' => null]])
        ->recordActions([
            ActionGroup::make([
                RestoreAction::make()->action('/projects/{key}/restore'),
                DeleteAction::make()->action('/projects/{key}'),
            ])->key('row'),
        ])
        ->toNode();

    // Restore is hidden on a live row but Delete is not, so the group stays.
    expect($node['props']['rows'][0])->not->toHaveKey('_hiddenActions');
});

// --- The presets' own defaults ------------------------------------------

it('gives each preset v5 label, colour, verb and key', function () {
    $node = Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Apollo']])
        ->recordActions([
            RestoreAction::make()->action('/projects/{key}/restore'),
            ForceDeleteAction::make()->action('/projects/{key}/force'),
            DeleteAction::make()->action('/projects/{key}'),
        ])
        ->toNode();

    [$restore, $force, $delete] = $node['props']['recordActions'];

    expect($restore['key'])->toBe('restore')
        ->and($restore['props']['label'])->toBe('Restore')
        ->and($restore['props']['color'])->toBe('gray')
        ->and($restore['props']['method'])->toBe('put')
        ->and($restore['props'])->toHaveKey('confirm')
        ->and($force['key'])->toBe('forceDelete')
        ->and($force['props']['label'])->toBe('Force delete')
        ->and($force['props']['color'])->toBe('danger')
        ->and($force['props']['method'])->toBe('delete')
        ->and($delete['key'])->toBe('delete')
        ->and($delete['props']['label'])->toBe('Delete')
        ->and($delete['props']['method'])->toBe('delete');
});

// --- D3: the bulk twins and the processing report -----------------------

it('gives each bulk twin v5 label, colour, verb and key', function () {
    $node = Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Apollo']])
        ->toolbarActions([
            RestoreBulkAction::make()->action('/projects/bulk-restore'),
            ForceDeleteBulkAction::make()->action('/projects/bulk-force'),
            DeleteBulkAction::make()->action('/projects/bulk-delete'),
        ])
        ->toNode();

    [$restore, $force, $delete] = $node['props']['toolbarActions'];

    expect($restore['key'])->toBe('restoreBulk')
        ->and($restore['props']['label'])->toBe('Restore selected')
        ->and($restore['props']['color'])->toBe('gray')
        ->and($force['key'])->toBe('forceDeleteBulk')
        ->and($force['props']['label'])->toBe('Force delete selected')
        ->and($force['props']['color'])->toBe('danger')
        ->and($delete['key'])->toBe('deleteBulk')
        ->and($delete['props']['label'])->toBe('Delete selected');
});

it('derives success only when every selected record was processed', function () {
    expect(BulkProcessingReport::for(3)->status())->toBe(BulkProcessingStatus::Success)
        ->and(BulkProcessingReport::for(3)->reportFailure()->status())->toBe(BulkProcessingStatus::Partial)
        ->and(BulkProcessingReport::for(3)->reportFailure(3)->status())->toBe(BulkProcessingStatus::Failure)
        // An empty selection: nothing was asked for and nothing failed, which
        // is v5's own arithmetic at nought equals nought.
        ->and(BulkProcessingReport::for(0)->status())->toBe(BulkProcessingStatus::Success);
});

it('counts what succeeded rather than only what failed', function () {
    $report = BulkProcessingReport::for(5)->reportFailure()->reportFailure(2);

    expect($report->total())->toBe(5)
        ->and($report->failed())->toBe(3)
        ->and($report->succeeded())->toBe(2);
});

it('refuses to report more failures than there were records', function () {
    BulkProcessingReport::for(2)->reportFailure(3);
})->throws(InvalidArgumentException::class, 'no longer describes the operation');

it('announces a partial outcome as partial rather than as success, with both counts', function () {
    BulkProcessingReport::for(4)->reportFailure()->notify();

    $flashed = Notification::flashed();

    // The whole point of D3: a bulk action that skipped a record says so. A
    // hand-rolled ->success() is what this exists to replace.
    expect($flashed)->toHaveCount(1)
        ->and($flashed[0]['title'])->toBe('Processed 3 of 4 records')
        ->and($flashed[0]['status'])->toBe('warning');
});

it('announces a whole success and a whole failure in their own words', function () {
    BulkProcessingReport::for(2)->notify();
    BulkProcessingReport::for(2)->reportFailure(2)->notify();

    $flashed = Notification::flashed();

    expect($flashed[0]['title'])->toBe('Processed 2 records')
        ->and($flashed[0]['status'])->toBe('success')
        ->and($flashed[1]['title'])->toBe('None of the 2 records could be processed')
        ->and($flashed[1]['status'])->toBe('danger');
});
