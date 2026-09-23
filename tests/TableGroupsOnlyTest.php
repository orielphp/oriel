<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\Summarizers\Average;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/*
 * ADR-0098: groupsOnly(), a report of one summary row per group. The claims
 * are about what is fetched and what is left out, so they run on sqlite.
 */
class GroupsOnlyRow extends Model
{
    protected $table = 'groups_only_rows';

    protected $guarded = [];

    public $timestamps = false;

    public function owner(): BelongsTo
    {
        return $this->belongsTo(GroupsOnlyOwner::class, 'owner_id');
    }
}

class GroupsOnlyOwner extends Model
{
    protected $table = 'groups_only_owners';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('groups_only_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('groups_only_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status')->nullable();
        $table->foreignId('owner_id')->nullable();
        $table->integer('budget');
        $table->integer('score')->nullable();
    });

    GroupsOnlyOwner::insert([['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Zoe']]);

    GroupsOnlyRow::insert([
        ['id' => 1, 'name' => 'A1', 'status' => 'active', 'owner_id' => 1, 'budget' => 10],
        ['id' => 2, 'name' => 'A2', 'status' => 'active', 'owner_id' => 2, 'budget' => 20],
        ['id' => 3, 'name' => 'A3', 'status' => 'active', 'owner_id' => null, 'budget' => 30],
        ['id' => 4, 'name' => 'P1', 'status' => 'planned', 'owner_id' => 1, 'budget' => 5],
        ['id' => 5, 'name' => 'P2', 'status' => 'planned', 'owner_id' => 2, 'budget' => 7],
        ['id' => 6, 'name' => 'N1', 'status' => null, 'owner_id' => null, 'budget' => 1],
        ['id' => 7, 'name' => 'E1', 'status' => '', 'owner_id' => null, 'budget' => 2],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('groups_only_rows');
    Schema::dropIfExists('groups_only_owners');
});

function groupsOnlyTable(bool $groupsOnly = true): Table
{
    return Table::make('rows')
        ->query(GroupsOnlyRow::query())
        ->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('budget')->summarize(Sum::make()),
        ])
        ->filters([SelectFilter::make('owner')->attribute('owner_id')->options(['1' => 'Ada', '2' => 'Zoe'])])
        ->groups([Group::make('status'), Group::make('owner.name')->label('Owner')])
        ->defaultGroup('status')
        ->paginationPageOptions([2])
        ->defaultPaginationPageOption(2)
        ->toolbarActions([BulkAction::make('Archive selected')->action('/rows/archive')])
        ->groupsOnly($groupsOnly);
}

/**
 * @return array<string, mixed>
 */
function groupsOnlyProps(Table $table, string $query = ''): array
{
    app()->instance('request', Request::create('/rows'.($query === '' ? '' : '?'.$query)));

    return $table->toNode()['props'];
}

/**
 * @param  array<string, mixed>  $props
 * @return list<array{0: string, 1: string, 2: mixed}>
 */
function groupsOnlyReport(array $props): array
{
    return array_map(
        static fn (array $group): array => [$group['key'], $group['summary']['heading'] ?? null, $group['summary']['values']['budget'] ?? null],
        $props['groups'] ?? [],
    );
}

it('draws one summary row per group across the whole filtered set, headed by the title alone', function () {
    $props = groupsOnlyProps(groupsOnlyTable());

    // Every group, although the page size is two: there are no pages.
    expect(groupsOnlyReport($props))->toBe([
        ['', 'Status: None', '3'],
        ['active', 'Status: active', '60'],
        ['planned', 'Status: planned', '12'],
    ])
        ->and($props['groupsOnly'])->toBeTrue()
        ->and(array_column($props['groups'], 'count'))->toBe([2, 3, 2]);
});

it('omits the records, the pager, the sort and the page summary, and keeps the total', function () {
    $props = groupsOnlyProps(groupsOnlyTable(), 'sort=-name');

    expect($props)->not->toHaveKey('rows')
        ->and($props)->not->toHaveKey('pagination')
        ->and($props)->not->toHaveKey('sort')
        ->and(array_column($props['summaries'], 'values'))->toBe([['budget' => '75']]);

    // The positive control: the same table without the flag has all four.
    $plain = groupsOnlyProps(groupsOnlyTable(groupsOnly: false), 'sort=-name');

    expect($plain['rows'])->toHaveCount(2)
        ->and($plain['pagination']['total'])->toBe(7)
        ->and($plain['sort'])->toBe(['column' => 'name', 'direction' => 'desc'])
        ->and($plain['summaries'])->toHaveCount(2)
        ->and($plain)->not->toHaveKey('groupsOnly');
});

it('fetches no record: the grouped query, its samples, the blank group\'s re-read and the total', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    groupsOnlyProps(groupsOnlyTable());

    // A page of records reads `limit 2 offset n`; the aggregates read one row.
    $paged = array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'offset') || str_contains($sql, 'limit 2'));

    expect($paged)->toBe([])
        ->and($queries)->toHaveCount(4);

    // The control: the same table without the flag does read a page.
    $queries = [];
    groupsOnlyProps(groupsOnlyTable(groupsOnly: false));

    expect(array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'limit 2')))->not->toBe([]);
});

it('carries no group checkbox keys, because a groups-only table has no records to select', function () {
    $props = groupsOnlyProps(groupsOnlyTable());

    expect(array_filter(array_column($props['groups'], 'keys')))->toBe([])
        // The control: grouped without the flag, the same table's group carries its keys.
        ->and(groupsOnlyProps(groupsOnlyTable(groupsOnly: false), 'page=2')['groups'][0]['keys'])->toBe(['1', '2', '3']);
});

it('follows the group direction the reader chose', function () {
    expect(array_column(groupsOnlyProps(groupsOnlyTable(), 'group=-status')['groups'], 'key'))->toBe(['planned', 'active', '']);
});

it('narrows the groups by the search and the filters, and drops a group left empty', function () {
    expect(groupsOnlyReport(groupsOnlyProps(groupsOnlyTable(), 'filter[owner][value]=1')))->toBe([
        ['active', 'Status: active', '10'],
        ['planned', 'Status: planned', '5'],
    ])
        ->and(groupsOnlyReport(groupsOnlyProps(groupsOnlyTable(), 'search=P')))->toBe([['planned', 'Status: planned', '12']]);
});

it('reports a relation path group, the blank owner as its own row', function () {
    expect(groupsOnlyReport(groupsOnlyProps(groupsOnlyTable(), 'group=owner.name')))->toBe([
        ['', 'Owner: None', '33'],
        ['Ada', 'Owner: Ada', '15'],
        ['Zoe', 'Owner: Zoe', '27'],
    ]);
});

it('re-reads a blank group\'s average rather than merging two stored values by hand', function () {
    $table = groupsOnlyTable()->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Average::make())]);

    // NULL (1) and '' (2) are one group whose average is 1.5, which no merge of
    // the two per-value averages would produce unless it re-read them.
    expect(groupsOnlyProps($table)['groups'][0]['summary']['values']['budget'])->toBe('1.5');
});

it('titles and describes each group from its own row, as the grouped rows do', function () {
    $table = groupsOnlyTable()->groups([
        Group::make('status')
            ->getTitleFromRecordUsing(fn (GroupsOnlyRow $record): string => 'Title '.strtoupper((string) $record->status))
            ->getDescriptionFromRecordUsing(fn (GroupsOnlyRow $record): string => 'About '.$record->status),
    ]);

    $groups = groupsOnlyProps($table)['groups'];

    // The same group rendered with its records is the reference.
    $grouped = groupsOnlyProps($table->groupsOnly(false), 'page=2')['groups'][0];

    expect($grouped['key'])->toBe('active')
        ->and($groups[1]['title'])->toBe($grouped['title'])
        ->and($groups[1]['title'])->toBe('Status: Title ACTIVE')
        ->and($groups[1]['description'])->toBe($grouped['description'])
        ->and($groups[1]['description'])->toBe('About active')
        ->and($groups[1]['summary']['heading'])->toBe('Status: Title ACTIVE');
});

it('is an ordinary paginated, sorted table while no group is active, where v5 is not', function () {
    $props = groupsOnlyProps(groupsOnlyTable(), 'group=&sort=-name');

    expect($props)->not->toHaveKey('groupsOnly')
        ->and($props)->not->toHaveKey('groups')
        ->and($props['rows'])->toHaveCount(2)
        ->and(array_column($props['rows'], 'name'))->toBe(['P2', 'P1'])
        ->and($props['pagination']['total'])->toBe(7);
});

it('stands down while the reader reorders, as grouping itself does', function () {
    $table = groupsOnlyTable()->reorderable('id')->reorderUsing('/rows/reorder');

    $props = groupsOnlyProps($table, 'reordering=1');

    expect($props)->not->toHaveKey('groupsOnly')
        ->and($props['rows'])->not->toBe([]);
});

it('refuses groupsOnly() on a table with no summarized column, or with no groups', function () {
    $unsummarized = groupsOnlyTable()->columns([TextColumn::make('name'), TextColumn::make('budget')]);

    expect(fn () => groupsOnlyProps($unsummarized))
        ->toThrow(InvalidArgumentException::class, 'groupsOnly() shows each group\'s summary row in place of its records, and no column here is summarized')
        ->and(fn () => groupsOnlyProps(Table::make('rows')->query(GroupsOnlyRow::query())->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Sum::make())])->groupsOnly()))
        ->toThrow(InvalidArgumentException::class, 'groupsOnly() shows each group\'s summary row in place of its records, and this table declares no groups()');

    // Controls: the flag off leaves both tables legal.
    expect(groupsOnlyProps(groupsOnlyTable(groupsOnly: false)->columns([TextColumn::make('name'), TextColumn::make('budget')])))->toHaveKey('rows');
});

it('reports a records() table by its keys, merging the runs an unsorted array holds', function () {
    $table = Table::make('rows')
        ->records([
            ['_key' => 'a', 'name' => 'A', 'status' => 'x', 'budget' => 3],
            ['_key' => 'b', 'name' => 'B', 'status' => 'y', 'budget' => 4],
            ['_key' => 'c', 'name' => 'C', 'status' => 'x', 'budget' => 5],
        ])
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Sum::make())])
        ->groups([Group::make('status')])
        ->defaultGroup('status')
        ->groupsOnly();

    $props = groupsOnlyProps($table);

    expect(groupsOnlyReport($props))->toBe([['x', 'Status: x', '8'], ['y', 'Status: y', '4']])
        ->and(array_column($props['groups'], 'count'))->toBe([2, 1])
        ->and($props)->not->toHaveKey('rows')
        ->and($props)->not->toHaveKey('pagination');
});

it('draws a group whose summaries all came out empty, naming each summarized column', function () {
    // Review finding 5. Only the active group scores, so the blank and planned
    // groups average nothing, and without their summary the renderer, which
    // draws a groupsOnly row from its summary, dropped both groups.
    GroupsOnlyRow::query()->whereIn('id', [1, 2])->update(['score' => 4]);

    $table = groupsOnlyTable()->columns([
        TextColumn::make('name'),
        TextColumn::make('budget')->summarize(Sum::make()),
        TextColumn::make('score')->summarize(Average::make()),
    ]);

    $groups = groupsOnlyProps($table)['groups'];

    expect(array_column($groups, 'key'))->toBe(['', 'active', 'planned'])
        ->and(array_map(static fn (array $group): array => array_keys($group['summary']['values']), $groups))
        ->toBe([['budget', 'score'], ['budget', 'score'], ['budget', 'score']])
        ->and($groups[0]['summary']['values']['score'])->toBe([])
        ->and($groups[1]['summary']['values']['score'])->toBe('4');
});

it('names each summarized column on a records() report too', function () {
    $table = Table::make('rows')
        ->records([
            ['_key' => 'a', 'name' => 'A', 'status' => 'x', 'score' => null],
            ['_key' => 'b', 'name' => 'B', 'status' => 'y', 'score' => 5],
        ])
        ->columns([TextColumn::make('name'), TextColumn::make('score')->summarize(Average::make())])
        ->groups([Group::make('status')])
        ->defaultGroup('status')
        ->groupsOnly();

    $groups = groupsOnlyProps($table)['groups'];

    expect($groups[0]['summary']['values'])->toBe(['score' => []])
        ->and($groups[1]['summary']['values'])->toBe(['score' => '5']);
});
