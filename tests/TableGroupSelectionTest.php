<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/*
 * ADR-0098: the group checkbox selects its WHOLE group across every page, as
 * v5's does by default, by carrying the group's selectable keys on its
 * descriptor. The claims are about which rows a group holds beyond the page,
 * so they run on a real sqlite model.
 */
class GroupSelectRow extends Model
{
    protected $table = 'group_select_rows';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['done' => 'boolean', 'published_at' => 'datetime'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(GroupSelectOwner::class, 'owner_id');
    }
}

class GroupSelectOwner extends Model
{
    protected $table = 'group_select_owners';

    protected $guarded = [];

    public $timestamps = false;
}

class GroupSelectAccessorRow extends GroupSelectRow
{
    protected function status(): Attribute
    {
        return Attribute::make(get: fn (?string $value): string => strtoupper((string) $value));
    }
}

beforeEach(function () {
    Schema::create('group_select_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('group_select_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status')->nullable();
        $table->foreignId('owner_id')->nullable();
        $table->integer('budget');
        $table->boolean('locked')->default(false);
        $table->boolean('done')->nullable();
        $table->dateTime('published_at')->nullable();
    });

    GroupSelectOwner::insert([['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Zoe']]);

    // Ordered by status ascending, sqlite reads NULL, '', active, planned: the
    // blank group is two stored values under one key, and with two rows a page
    // the active group spans pages 2 and 3.
    GroupSelectRow::insert([
        ['id' => 1, 'name' => 'A1', 'status' => 'active', 'owner_id' => 1, 'budget' => 10, 'locked' => false, 'done' => true, 'published_at' => '2026-03-04 09:00:00'],
        ['id' => 2, 'name' => 'A2', 'status' => 'active', 'owner_id' => 2, 'budget' => 20, 'locked' => false, 'done' => false, 'published_at' => '2026-03-04 17:00:00'],
        ['id' => 3, 'name' => 'A3', 'status' => 'active', 'owner_id' => null, 'budget' => 30, 'locked' => false, 'done' => true, 'published_at' => '2026-03-05 08:00:00'],
        ['id' => 4, 'name' => 'P1', 'status' => 'planned', 'owner_id' => 1, 'budget' => 5, 'locked' => false, 'done' => false, 'published_at' => '2026-03-05 20:00:00'],
        ['id' => 5, 'name' => 'P2', 'status' => 'planned', 'owner_id' => 2, 'budget' => 7, 'locked' => true, 'done' => null, 'published_at' => null],
        ['id' => 6, 'name' => 'N1', 'status' => null, 'owner_id' => null, 'budget' => 1, 'locked' => false, 'done' => null, 'published_at' => null],
        ['id' => 7, 'name' => 'E1', 'status' => '', 'owner_id' => null, 'budget' => 2, 'locked' => false, 'done' => null, 'published_at' => null],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('group_select_rows');
    Schema::dropIfExists('group_select_owners');
});

function groupSelectTable(string $group = 'status', ?Group $declared = null, string $model = GroupSelectRow::class): Table
{
    return Table::make('rows')
        ->query($model::query())
        ->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('budget'),
        ])
        ->filters([SelectFilter::make('status')->options(['active' => 'Active', 'planned' => 'Planned'])])
        ->groups([$declared ?? Group::make($group)])
        ->defaultGroup($declared?->getId() ?? $group)
        ->paginationPageOptions([2])
        ->defaultPaginationPageOption(2)
        ->toolbarActions([BulkAction::make('Archive selected')->action('/rows/archive')]);
}

/**
 * @return array<string, mixed>
 */
function groupSelectProps(Table $table, string $query = ''): array
{
    app()->instance('request', Request::create('/rows'.($query === '' ? '' : '?'.$query)));

    return $table->toNode()['props'];
}

/**
 * @return array<string, list<string>|null>
 */
function groupSelectKeys(Table $table, string $query = ''): array
{
    $byKey = [];

    foreach (groupSelectProps($table, $query)['groups'] ?? [] as $descriptor) {
        $byKey[$descriptor['key']] = $descriptor['keys'] ?? null;
    }

    return $byKey;
}

it('carries every key of a group across every page, not only the run on this page', function () {
    // Page 2 renders A1 and A2; A3 sits on page 3 and is still in the group.
    expect(groupSelectKeys(groupSelectTable(), 'page=2'))->toBe(['active' => ['1', '2', '3']])
        // Page 3 renders A3 (continued) and P1: both groups whole.
        ->and(groupSelectKeys(groupSelectTable(), 'page=3'))->toBe(['active' => ['1', '2', '3'], 'planned' => ['4', '5']]);
});

it('collects every stored value of one key, so the blank group holds NULL and the empty string', function () {
    expect(groupSelectKeys(groupSelectTable(), 'page=1'))->toBe(['' => ['6', '7']]);
});

it('narrows a group\'s keys by the search and the filters, as the rows are', function () {
    expect(groupSelectKeys(groupSelectTable(), 'search=A1'))->toBe(['active' => ['1']])
        ->and(groupSelectKeys(groupSelectTable(), 'filter[status][value]=planned'))->toBe(['planned' => ['4', '5']]);
});

it('leaves out a record the selectability predicate refuses', function () {
    $table = groupSelectTable()->checkIfRecordIsSelectableUsing(fn (GroupSelectRow $record): bool => ! $record->locked);

    expect(groupSelectKeys($table, 'page=3'))->toBe(['active' => ['1', '2', '3'], 'planned' => ['4']]);
});

it('keys a relation path group the way its rows are keyed, the blank owner included', function () {
    expect(groupSelectKeys(groupSelectTable('owner.name')->paginationPageOptions([10])->defaultPaginationPageOption(10)))
        ->toBe(['' => ['3', '6', '7'], 'Ada' => ['1', '4'], 'Zoe' => ['2', '5']]);
});

it('keys a boolean group with false and NULL as the one blank group', function () {
    expect(groupSelectKeys(groupSelectTable('done')->paginationPageOptions([10])->defaultPaginationPageOption(10)))
        ->toBe(['' => ['2', '4', '5', '6', '7'], '1' => ['1', '3']]);
});

it('keys a date group by the day', function () {
    $table = groupSelectTable(declared: Group::make('published_at')->date())->paginationPageOptions([10])->defaultPaginationPageOption(10);

    expect(groupSelectKeys($table))->toBe(['' => ['5', '6', '7'], '2026-03-04' => ['1', '2'], '2026-03-05' => ['3', '4']]);
});

it('stays page scoped under selectCurrentPageOnly(), which is v5\'s own opt-out', function () {
    // The positive control is the first test: the same page carries keys.
    expect(groupSelectKeys(groupSelectTable()->selectCurrentPageOnly(), 'page=2'))->toBe(['active' => null]);
});

it('carries no keys on a table with no selection', function () {
    $table = groupSelectTable()->toolbarActions([]);

    expect(groupSelectKeys($table, 'page=2'))->toBe(['active' => null])
        ->and(groupSelectKeys($table->selectable(), 'page=2'))->toBe(['active' => ['1', '2', '3']]);
});

it('carries no keys on a records() table, whose single page already holds every group whole', function () {
    $table = Table::make('rows')
        ->records([['_key' => 'a', 'name' => 'A', 'status' => 'x'], ['_key' => 'b', 'name' => 'B', 'status' => 'x']])
        ->columns([TextColumn::make('name')])
        ->groups([Group::make('status')])
        ->defaultGroup('status')
        ->toolbarActions([BulkAction::make('Archive selected')->action('/rows/archive')]);

    $groups = groupSelectProps($table)['groups'];

    expect($groups)->toHaveCount(1)
        ->and($groups[0]['count'])->toBe(2)
        ->and($groups[0])->not->toHaveKey('keys');
});

it('costs the same number of queries for one group on the page as for two', function () {
    $total = 0;
    DB::listen(function () use (&$total): void {
        $total++;
    });

    groupSelectKeys(groupSelectTable(), 'page=2');
    $one = $total;
    groupSelectKeys(groupSelectTable(), 'page=3');
    $two = $total - $one;

    expect($two)->toBe($one);
});

it('reads the group\'s stored values in ONE grouped query shared with the per-group summaries', function () {
    $grouped = 0;

    DB::listen(function ($query) use (&$grouped): void {
        if (str_contains($query->sql, 'group by "oriel_group_key"')) {
            $grouped++;
        }
    });

    $table = groupSelectTable()->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Sum::make())]);
    // Page 4 is where the planned group ends, so its descriptor carries both.
    $groups = groupSelectProps($table, 'page=4')['groups'];

    expect($groups[0]['keys'])->toBe(['4', '5'])
        ->and($groups[0]['summary']['values'])->toBe(['budget' => '12'])
        ->and($grouped)->toBe(1);
});

it('refuses a key closure or an accessor on a query table whose group checkbox spans pages', function () {
    $closure = Group::make('status')->getKeyFromRecordUsing(fn ($record): string => strtoupper((string) $record['status']));

    expect(fn () => groupSelectProps(groupSelectTable(declared: $closure)))
        ->toThrow(InvalidArgumentException::class, 'The group "status" derives its key with getKeyFromRecordUsing(), and its group checkbox selects the whole group across every page')
        ->and(fn () => groupSelectProps(groupSelectTable(model: GroupSelectAccessorRow::class)))
        ->toThrow(InvalidArgumentException::class, 'The group "status" reads "status" through an accessor on GroupSelectAccessorRow, and its group checkbox selects the whole group across every page');

    // The two ways out, each a positive control: page scope, or no selection.
    expect(groupSelectKeys(groupSelectTable(declared: $closure)->selectCurrentPageOnly(), 'page=2'))->toBe(['ACTIVE' => null])
        ->and(groupSelectKeys(groupSelectTable(declared: $closure)->toolbarActions([]), 'page=2'))->toBe(['ACTIVE' => null]);
});

it('does not advertise selectGroupsOnly() until a table asks for it', function () {
    expect(groupSelectProps(groupSelectTable()))->not->toHaveKey('selectGroupsOnly')
        ->and(groupSelectProps(groupSelectTable()->selectGroupsOnly()))->toHaveKey('selectGroupsOnly', true)
        ->and(groupSelectProps(groupSelectTable()->selectGroupsOnly(false)))->not->toHaveKey('selectGroupsOnly');
});

it('drops selectGroupsOnly() from a table with no selection, where it would govern nothing', function () {
    expect(groupSelectProps(groupSelectTable()->toolbarActions([])->selectGroupsOnly()))->not->toHaveKey('selectGroupsOnly')
        ->and(groupSelectProps(groupSelectTable()->toolbarActions([])->selectable()->selectGroupsOnly()))->toHaveKey('selectGroupsOnly', true);
});

it('accepts selectGroupsOnly() on a table with no groups, where it still removes the page-wide controls', function () {
    $table = Table::make('rows')
        ->query(GroupSelectRow::query())
        ->columns([TextColumn::make('name')])
        ->toolbarActions([BulkAction::make('Archive selected')->action('/rows/archive')])
        ->selectGroupsOnly();

    expect(groupSelectProps($table))->toHaveKey('selectGroupsOnly', true);
});

it('resolves a group\'s keys through the unchanged explicit envelope, held to the same gates', function () {
    $table = groupSelectTable();
    $keys = groupSelectKeys($table, 'page=3')['planned'];

    $request = Request::create('/rows/archive', 'POST', ['mode' => 'explicit', 'records' => $keys]);

    expect($table->selectedKeys($request))->toBe(['4', '5']);
});

it('carries a group\'s keys when the table\'s own query joins a table that has an id too', function () {
    // Review finding 1 on a plain query() table: the row-key cursor used a bare
    // `id`, which a join makes ambiguous.
    $table = groupSelectTable()->query(
        GroupSelectRow::query()
            ->join('group_select_owners', 'group_select_owners.id', '=', 'group_select_rows.owner_id')
            ->select('group_select_rows.*'),
    );

    expect(groupSelectKeys($table, 'page=1'))->toBe(['active' => ['1', '2']]);
});
