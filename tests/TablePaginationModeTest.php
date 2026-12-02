<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\Summarizers\Count;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Enums\PaginationMode;

/**
 * v5's Simple and Cursor pagination modes. v5 keys the cursor on the table's page name and
 * draws both modes identically, Previous and Next with no total, so the wire carries what
 * that pager reads off the paginator and nothing more.
 */
class ModeItem extends Model
{
    protected $table = 'mode_items';

    protected $guarded = [];

    public $timestamps = false;

    /**
     * @return BelongsTo<ModeOwner, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(ModeOwner::class, 'owner_id');
    }
}

class ModeOwner extends Model
{
    protected $table = 'mode_owners';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('mode_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('mode_items', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('team');
        $table->foreignId('owner_id')->nullable();
    });

    $owner = ModeOwner::create(['name' => 'Olive']);

    foreach (range(1, 12) as $n) {
        ModeItem::create(['name' => sprintf('Item %02d', $n), 'team' => $n <= 7 ? 'north' : 'south', 'owner_id' => $owner->id]);
    }
});

afterEach(function (): void {
    Schema::dropIfExists('mode_items');
    Schema::dropIfExists('mode_owners');
});

function modeTable(PaginationMode $mode): Table
{
    return Table::make('items')
        ->query(ModeItem::query())
        ->columns([TextColumn::make('name')])
        ->paginationPageOptions([5, 10])
        ->defaultPaginationPageOption(5)
        ->paginationMode($mode);
}

/**
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function modeProps(Table $table, array $query = []): array
{
    app()->instance('request', Request::create('/items', 'GET', $query));

    return $table->toNode()['props'];
}

/**
 * @param  array<string, mixed>  $props
 * @return list<string>
 */
function modeNames(array $props): array
{
    return array_column($props['rows'], 'name');
}

it('pages a simple table by number with no total, and says when there is more', function () {
    $first = modeProps(modeTable(PaginationMode::Simple));
    $last = modeProps(modeTable(PaginationMode::Simple), ['page' => '3']);

    expect($first['pagination'])->toBe(['page' => 1, 'perPage' => 5, 'pageOptions' => [5, 10], 'hasMorePages' => true])
        ->and(modeNames($first))->toBe(['Item 01', 'Item 02', 'Item 03', 'Item 04', 'Item 05'])
        ->and($last['pagination'])->toBe(['page' => 3, 'perPage' => 5, 'pageOptions' => [5, 10]])
        ->and(modeNames($last))->toBe(['Item 11', 'Item 12']);
});

// The page floor needs a ceiling: a page past PHP_INT_MAX saturates the cast, and the offset the
// paginator computes from it overflows into a float, a 500 from the address bar.
it('clamps an absurd page number in either counted mode rather than failing', function () {
    $counted = modeProps(modeTable(PaginationMode::Default), ['page' => '99999999999999999999999']);
    $simple = modeProps(modeTable(PaginationMode::Simple), ['page' => '99999999999999999999999']);

    expect($counted['pagination']['page'])->toBe(3)
        ->and(modeNames($counted))->toBe(['Item 11', 'Item 12'])
        ->and($simple['pagination']['page'])->toBe(1);
});

it('sends a simple table past its end back to the first page rather than an empty one with no controls', function () {
    $props = modeProps(modeTable(PaginationMode::Simple), ['page' => '9']);

    expect($props['pagination']['page'])->toBe(1)
        ->and(modeNames($props))->toBe(['Item 01', 'Item 02', 'Item 03', 'Item 04', 'Item 05']);
});

it('pages a cursor table by an opaque token on the page key, both ways', function () {
    $first = modeProps(modeTable(PaginationMode::Cursor));

    expect($first['pagination'])->toHaveKeys(['perPage', 'pageOptions', 'nextCursor'])
        ->and($first['pagination'])->not->toHaveKeys(['page', 'total', 'lastPage', 'previousCursor'])
        ->and(modeNames($first))->toBe(['Item 01', 'Item 02', 'Item 03', 'Item 04', 'Item 05']);

    $second = modeProps(modeTable(PaginationMode::Cursor), ['page' => $first['pagination']['nextCursor']]);

    expect(modeNames($second))->toBe(['Item 06', 'Item 07', 'Item 08', 'Item 09', 'Item 10'])
        ->and($second['pagination'])->toHaveKeys(['previousCursor', 'nextCursor']);

    $back = modeProps(modeTable(PaginationMode::Cursor), ['page' => $second['pagination']['previousCursor']]);

    expect(modeNames($back))->toBe(modeNames($first));
});

// A Laravel cursor is unsigned base64 JSON, so a reader can hand-edit it; one that decodes but
// names no order column throws UnexpectedValueException from Cursor::parameter() deep in the query
// builder.
it('starts a hand-edited cursor at the first page instead of throwing', function () {
    $edited = (new Cursor(['name' => 'Item 06'], true))->encode();

    $props = modeProps(modeTable(PaginationMode::Cursor), ['page' => $edited]);

    expect(modeNames($props))->toBe(['Item 01', 'Item 02', 'Item 03', 'Item 04', 'Item 05'])
        ->and($props['pagination'])->not->toHaveKey('previousCursor');
});

it('starts an undecodable cursor at the first page, as Laravel already does', function () {
    expect(modeNames(modeProps(modeTable(PaginationMode::Cursor), ['page' => 'not-a-cursor'])))
        ->toBe(['Item 01', 'Item 02', 'Item 03', 'Item 04', 'Item 05']);
});

// Laravel's own resolver looks the cursor name up as a literal key, so it never
// finds a namespaced `items[page]`: left to it, this table could not leave its
// first page. The bare key beside it belongs to another table and is ignored.
it('reads a namespaced table cursor off its own key and ignores the bare one', function () {
    $table = fn (): Table => modeTable(PaginationMode::Cursor)->queryStringIdentifier('items');
    $next = modeProps($table(), [])['pagination']['nextCursor'];

    expect(modeNames(modeProps($table(), ['items' => ['page' => $next]])))->toBe(['Item 06', 'Item 07', 'Item 08', 'Item 09', 'Item 10'])
        ->and(modeNames(modeProps($table(), ['page' => $next])))->toBe(['Item 01', 'Item 02', 'Item 03', 'Item 04', 'Item 05']);
});

it('puts every matching row on one cursor page when the reader chooses all', function () {
    $props = modeProps(modeTable(PaginationMode::Cursor)->paginationPageOptions([5, 'all'])->defaultPaginationPageOption(5), ['per_page' => 'all']);

    expect($props['rows'])->toHaveCount(12)
        ->and($props['pagination'])->toBe(['perPage' => 'all', 'pageOptions' => [5, 'all']]);
});

it('keeps the default mode on the numbered pager, byte for byte', function () {
    expect(modeProps(modeTable(PaginationMode::Default))['pagination'])
        ->toBe(['page' => 1, 'perPage' => 5, 'total' => 12, 'lastPage' => 3, 'pageOptions' => [5, 10]]);
});

it('draws the page summary on a simple table and none on a cursor one, as v5 does', function () {
    $summed = fn (PaginationMode $mode): Table => modeTable($mode)
        ->columns([TextColumn::make('team'), TextColumn::make('name')->summarize(Count::make())]);

    $simple = modeProps($summed(PaginationMode::Simple), ['page' => '2']);
    $cursor = modeProps($summed(PaginationMode::Cursor));

    expect(array_column($simple['summaries'], 'heading'))->toBe(['This page', 'Total'])
        ->and(array_column($cursor['summaries'], 'heading'))->toBe(['Total']);
});

it('marks a group that carries over onto the next cursor page', function () {
    $grouped = fn (): Table => modeTable(PaginationMode::Cursor)->groups([Group::make('team')])->defaultGroup('team');

    $next = modeProps($grouped())['pagination']['nextCursor'];
    $second = modeProps($grouped(), ['page' => $next]);

    // Items 1-7 are north: page two opens mid-north and closes on south.
    expect($second['groups'][0])->toMatchArray(['key' => 'north', 'continued' => true])
        ->and($second['groups'][1])->not->toHaveKey('continued');
});

it('refuses extreme links on a table that pages without a total', function () {
    expect(fn () => modeProps(modeTable(PaginationMode::Simple)->extremePaginationLinks()))
        ->toThrow(LogicException::class, 'extremePaginationLinks()');

    // Standing down where no pager is drawn, and the numbered pager keeps them.
    expect(modeProps(modeTable(PaginationMode::Cursor)->extremePaginationLinks()->paginated(false)))->not->toHaveKey('pagination')
        ->and(modeProps(modeTable(PaginationMode::Default)->extremePaginationLinks())['pagination']['extremeLinks'])->toBeTrue();
});

it('refuses a pagination mode on a records() table, which pages nothing', function () {
    $table = Table::make('static')
        ->records([['id' => 1, 'name' => 'One']])
        ->columns([TextColumn::make('name')])
        ->paginationMode(PaginationMode::Cursor);

    expect(fn () => modeProps($table))->toThrow(LogicException::class, 'paginationMode()');
});

// "Select all matching" is sized by the matching total, so a selectable table
// pays the count v5 pays in the same case, and only that table does.
it('counts the matching set for a selectable table in either mode, and only then', function () {
    $selectable = fn (PaginationMode $mode): Table => modeTable($mode)
        ->toolbarActions([BulkAction::make('Archive')->action('/items/archive')]);

    foreach ([PaginationMode::Simple, PaginationMode::Cursor] as $mode) {
        expect(modeProps($selectable($mode))['pagination']['total'])->toBe(12)
            ->and(modeProps($selectable($mode))['pagination'])->not->toHaveKey('lastPage')
            ->and(modeProps(modeTable($mode))['pagination'])->not->toHaveKey('total')
            ->and(modeProps($selectable($mode)->selectCurrentPageOnly())['pagination'])->not->toHaveKey('total');
    }
});

// v5's isSelectionEnabled() counts only a visible bulk action (HasBulkActions.php, the loop over
// getFlatBulkActions() asking isVisible()), so a reader whose bulk actions are all hidden pays for
// no count and draws no selection chrome.
it('does not turn selection on, or count the matching set, for a reader whose bulk actions are all hidden', function () {
    $hidden = fn (PaginationMode $mode, array $actions): Table => modeTable($mode)->toolbarActions($actions);
    $archive = fn (): BulkAction => BulkAction::make('Archive')->action('/items/archive');

    foreach ([PaginationMode::Simple, PaginationMode::Cursor] as $mode) {
        foreach ([[$archive()->visible(false)], [ActionGroup::make([$archive()->visible(false)])]] as $actions) {
            $props = modeProps($hidden($mode, $actions));

            expect($props['pagination'])->not->toHaveKey('total')
                ->and($props['translations'] ?? [])->not->toHaveKey('selectRow');
        }

        // The positive controls: a visible one, bare or inside a group, or one beside a hidden one.
        foreach ([[$archive()], [ActionGroup::make([$archive()])], [$archive()->visible(false), $archive()->key('b')]] as $actions) {
            $props = modeProps($hidden($mode, $actions));

            expect($props['pagination']['total'])->toBe(12)
                ->and($props['translations'])->toHaveKey('selectRow');
        }
    }
});

// Measured: a relation-path sort orders by a correlated subquery, and Laravel's cursorPaginate()
// dies on it (array_flip over an Expression), so a reader clicking that header would get a 500. A
// cursor orders by plain columns only.
it('refuses a cursor table an order that is not a plain column, and leaves simple mode alone', function () {
    $pathSort = fn (PaginationMode $mode): Table => modeTable($mode)
        ->columns([TextColumn::make('name'), TextColumn::make('owner.name')->sortable()]);

    expect(fn () => modeProps($pathSort(PaginationMode::Cursor)))->toThrow(LogicException::class, '[owner.name]')
        ->and(fn () => modeProps(modeTable(PaginationMode::Cursor)->groups([Group::make('owner.name')])))->toThrow(LogicException::class, '[owner.name]');

    // The controls: a plain column pages by cursor, and simple mode sorts the
    // same relation path by offset, so the refusal is the cursor's alone.
    expect(modeNames(modeProps(modeTable(PaginationMode::Cursor)->defaultSort('name', 'desc'))))->toBe(['Item 12', 'Item 11', 'Item 10', 'Item 09', 'Item 08'])
        ->and(modeProps($pathSort(PaginationMode::Simple), ['sort' => 'owner.name'])['sort'])->toBe(['column' => 'owner.name', 'direction' => 'asc']);
});
