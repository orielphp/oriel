<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Support\Contracts\HasLabel;

/**
 * Record grouping. A real model on in-memory sqlite wherever the claim is about SQL, because the
 * load-bearing half of this feature is which ORDER BY clause leads and what a relation path
 * compiles to.
 */
class GroupedRow extends Model
{
    protected $table = 'grouped_rows';

    protected $guarded = [];

    public $timestamps = false;

    public function owner(): BelongsTo
    {
        return $this->belongsTo(GroupOwner::class, 'owner_id');
    }
}

/** The same table with its timestamp CAST, which is how a real model holds one. */
class CastGroupedRow extends GroupedRow
{
    protected $casts = ['published_at' => 'datetime'];
}

class GroupOwner extends Model
{
    protected $table = 'group_owners';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('group_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('grouped_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('status');
        $table->string('name');
        $table->foreignId('owner_id')->nullable();
        $table->dateTime('published_at')->nullable();
    });

    GroupOwner::insert([
        ['id' => 1, 'name' => 'Zoe'],
        ['id' => 2, 'name' => 'Ada'],
    ]);

    // Deliberately interleaved by id, so a grouped render can only be contiguous
    // if the group clause actually reached the database.
    GroupedRow::insert([
        // Two rows share a DAY and differ by the hour, which is the only shape
        // that can tell a date() group from a plain column group.
        ['id' => 1, 'status' => 'active', 'name' => 'One', 'owner_id' => 1, 'published_at' => '2026-03-04 09:15:00'],
        ['id' => 2, 'status' => 'archived', 'name' => 'Two', 'owner_id' => 2, 'published_at' => '2026-03-04 17:40:00'],
        ['id' => 3, 'status' => 'active', 'name' => 'Three', 'owner_id' => null, 'published_at' => '2026-03-05 08:00:00'],
        ['id' => 4, 'status' => 'archived', 'name' => 'Four', 'owner_id' => 1, 'published_at' => null],
        ['id' => 5, 'status' => 'active', 'name' => 'Five', 'owner_id' => 2, 'published_at' => '2026-03-05 21:05:00'],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('grouped_rows');
    Schema::dropIfExists('group_owners');
});

/** @return array<string, mixed> */
function groupedProps(Table $table, Request $request = new Request): array
{
    app()->instance('request', $request);

    return $table->toNode()['props'];
}

function groupedTable(): Table
{
    return Table::make('rows')
        ->query(GroupedRow::query())
        ->columns([
            TextColumn::make('name')->sortable(),
            TextColumn::make('status')->sortable(),
        ]);
}

/** The ORDER BY the table actually emitted, read off the query log rather than reconstructed. */
function groupedOrderBy(Table $table, Request $request = new Request): string
{
    DB::enableQueryLog();

    groupedProps($table, $request);

    $select = collect(DB::getQueryLog())
        ->pluck('query')
        ->first(static fn (string $sql): bool => str_contains($sql, 'order by'));

    DB::disableQueryLog();

    return (string) $select;
}

it('carries no grouping keys at all on a table that declares none', function () {
    // The additive guarantee. A table that declares no groups serializes as before, and canonical
    // minimisation is what makes that true rather than a fixture diff nobody ran.
    $props = groupedProps(groupedTable());

    expect($props)->not->toHaveKey('group')
        ->and($props)->not->toHaveKey('groups')
        ->and($props)->not->toHaveKey('groupOptions')
        ->and($props['translations'])->not->toHaveKey('groupBy');
});

it('offers the declared groups with labels derived exactly as a column label is', function () {
    $props = groupedProps(groupedTable()->groups([
        Group::make('status'),
        Group::make('owner.name'),
        Group::make('name')->label('Project name'),
    ]));

    expect($props['groupOptions'])->toBe([
        ['value' => 'status', 'label' => 'Status'],
        // v5's derivation keeps the FIRST segment of a two-segment key, which is
        // the shared HasDisplayLabel transform rather than a second one here.
        ['value' => 'owner.name', 'label' => 'Owner'],
        ['value' => 'name', 'label' => 'Project name'],
    ]);

    // Declared but not applied: the selector exists, nothing is grouped yet.
    expect($props)->not->toHaveKey('group')
        ->and($props)->not->toHaveKey('groups');
});

it('applies the default group and describes each contiguous run', function () {
    $props = groupedProps(
        groupedTable()->groups([Group::make('status')])->defaultGroup('status'),
    );

    expect($props['group'])->toBe(['key' => 'status'])
        ->and($props['groups'])->toBe([
            ['key' => 'active', 'title' => 'Status: active', 'count' => 3],
            ['key' => 'archived', 'title' => 'Status: archived', 'count' => 2],
        ]);

    // The descriptors have to describe THESE rows: counts summing to the page and
    // the rows genuinely contiguous, not merely sorted somewhere else.
    expect(array_column($props['rows'], 'status'))
        ->toBe(['active', 'active', 'active', 'archived', 'archived']);
});

it('opens a new group on the KEY, so two neighbours that read alike stay two groups', function () {
    // The divergence from v5, and it is reachable rather than theoretical: v5 compares the
    // rendered TITLE and keys collapse state on it too, so a getTitleFromRecordUsing() that is
    // not injective merges distinct groups under one header and folds them together.
    $props = groupedProps(
        groupedTable()
            ->groups([
                Group::make('status')
                    ->titlePrefixedWithLabel(false)
                    ->getTitleFromRecordUsing(fn (): string => 'Everything'),
            ])
            ->defaultGroup('status'),
    );

    expect($props['groups'])->toBe([
        ['key' => 'active', 'title' => 'Everything', 'count' => 3],
        ['key' => 'archived', 'title' => 'Everything', 'count' => 2],
    ]);
});

it('derives the title and the description on the server, where a closure can run', function () {
    $props = groupedProps(
        groupedTable()
            ->groups([
                Group::make('status')
                    ->getTitleFromRecordUsing(fn (GroupedRow $record): string => strtoupper($record->status))
                    ->getDescriptionFromRecordUsing(fn (string $title): string => "everything {$title}"),
            ])
            ->defaultGroup('status'),
    );

    expect($props['groups'])->toBe([
        ['key' => 'active', 'title' => 'Status: ACTIVE', 'count' => 3, 'description' => 'everything Status: ACTIVE'],
        ['key' => 'archived', 'title' => 'Status: ARCHIVED', 'count' => 2, 'description' => 'everything Status: ARCHIVED'],
    ]);
});

it('drops the label prefix when asked, which v5 carries by default', function () {
    $props = groupedProps(
        groupedTable()
            ->groups([Group::make('status')->titlePrefixedWithLabel(false)])
            ->defaultGroup('status'),
    );

    expect(array_column($props['groups'], 'title'))->toBe(['active', 'archived']);
});

it('gives a blank value its own group with a readable title', function () {
    // "No owner" is an answer, not an error. v5 renders "Owner: " with nothing
    // after it here, because its title falls out of a null key.
    $props = groupedProps(
        groupedTable()->groups([Group::make('owner.name')])->defaultGroup('owner.name'),
    );

    $blank = collect($props['groups'])->firstWhere('key', '');

    expect($blank)->not->toBeNull()
        ->and($blank['title'])->toBe('Owner: None')
        ->and($blank['count'])->toBe(1);
});

it('lets the reader pick a group, in the dialect sort already speaks', function () {
    $table = fn (): Table => groupedTable()->groups([Group::make('status'), Group::make('name')]);

    expect(groupedProps($table(), Request::create('/rows', 'GET', ['group' => 'status']))['group'])
        ->toBe(['key' => 'status']);

    expect(groupedProps($table(), Request::create('/rows', 'GET', ['group' => '-status']))['group'])
        ->toBe(['key' => 'status', 'direction' => 'desc']);

    expect(array_column(
        groupedProps($table(), Request::create('/rows', 'GET', ['group' => '-status']))['groups'],
        'key',
    ))->toBe(['archived', 'active']);
});

it('lets an explicit empty value turn grouping off, which a default group otherwise makes impossible', function () {
    $props = groupedProps(
        groupedTable()->groups([Group::make('status')])->defaultGroup('status'),
        Request::create('/rows', 'GET', ['group' => '']),
    );

    expect($props)->not->toHaveKey('group')
        ->and($props)->not->toHaveKey('groups')
        // The positive control: the same table with no parameter IS grouped, so
        // this assertion is about the empty value rather than about grouping
        // being broken.
        ->and(groupedProps(
            groupedTable()->groups([Group::make('status')])->defaultGroup('status'),
        ))->toHaveKey('group');
});

it('ignores a group id nobody declared, exactly as an unsortable sort column is ignored', function () {
    $props = groupedProps(
        groupedTable()->groups([Group::make('status')])->defaultGroup('status'),
        Request::create('/rows', 'GET', ['group' => 'owner_id']),
    );

    expect($props['group'])->toBe(['key' => 'status']);
});

it('puts the group clause in front of the reader sort, so a click orders WITHIN a group', function () {
    $sql = groupedOrderBy(
        groupedTable()->groups([Group::make('status')])->defaultGroup('status'),
        Request::create('/rows', 'GET', ['sort' => '-name']),
    );

    expect($sql)->toContain('order by "status" asc, "name" desc');
});

it('compiles a relationship group to the correlated subquery ADR-0055 already built', function () {
    // RelationPath::orderSubquery() is Oriel's equivalent of v5's RelationshipOrderer, so a group
    // order is an ordinary SortExpression::column() over the path.
    $sql = groupedOrderBy(
        groupedTable()->groups([Group::make('owner.name')])->defaultGroup('owner.name'),
    );

    expect($sql)->toContain('order by (select "group_owners"."name" from "group_owners" where "group_owners"."id" = "grouped_rows"."owner_id" limit 1) asc');
});

it('orders the rows by the related value rather than merely emitting the clause', function () {
    $props = groupedProps(
        groupedTable()->groups([Group::make('owner.name')])->defaultGroup('owner.name'),
    );

    // Ada (owner 2) before Zoe (owner 1), and the ownerless row in its own group.
    expect(array_column($props['groups'], 'title'))
        ->toBe(['Owner: None', 'Owner: Ada', 'Owner: Zoe']);
});

it('lets a click on the grouped column steer the GROUP rather than emit a dead clause', function () {
    // v5 appends both, so `order by status asc, status desc` reaches the driver
    // with a second clause that can never do anything and a header showing a
    // direction the query does not apply.
    $request = Request::create('/rows', 'GET', ['sort' => '-status']);

    $sql = groupedOrderBy(
        groupedTable()->groups([Group::make('status')])->defaultGroup('status'),
        $request,
    );

    expect(substr_count($sql, '"status"'))->toBe(1)
        ->and($sql)->toContain('order by "status" desc');

    expect(groupedProps(
        groupedTable()->groups([Group::make('status')])->defaultGroup('status'),
        $request,
    )['group'])->toBe(['key' => 'status', 'direction' => 'desc']);
});

it('suppresses grouping while the reader is reordering, which is v5s own rule', function () {
    $props = groupedProps(
        groupedTable()
            ->reorderable('id')->reorderUsing('/rows/reorder')
            ->groups([Group::make('status')])
            ->defaultGroup('status'),
        Request::create('/rows', 'GET', ['reordering' => '1']),
    );

    expect($props)->not->toHaveKey('group')
        ->and($props)->not->toHaveKey('groups')
        // Declaring both stays legal: the positive control is that grouping comes
        // straight back once reorder mode is off.
        ->and(groupedProps(
            groupedTable()
                ->reorderable('id')->reorderUsing('/rows/reorder')
                ->groups([Group::make('status')])
                ->defaultGroup('status'),
        ))->toHaveKey('group');
});

it('marks a run that carries over from the previous page', function () {
    // v5 re-emits the header with nothing marking it, because $previousRecordGroupTitle is
    // re-initialized per page render, so a continued group is indistinguishable from a new one.
    $table = fn (): Table => groupedTable()
        ->groups([Group::make('status')])
        ->defaultGroup('status')
        ->paginationPageOptions([2]);

    $first = groupedProps($table(), Request::create('/rows', 'GET', ['per_page' => '2']));
    $second = groupedProps($table(), Request::create('/rows', 'GET', ['per_page' => '2', 'page' => '2']));

    expect($first['groups'])->toBe([['key' => 'active', 'title' => 'Status: active', 'count' => 2]]);

    // Page 2 opens mid-"active", so its first descriptor says so.
    expect($second['groups'])->toBe([
        ['key' => 'active', 'title' => 'Status: active', 'count' => 1, 'continued' => true],
        ['key' => 'archived', 'title' => 'Status: archived', 'count' => 1],
    ]);
});

it('does not mark a run that merely happens to start a page', function () {
    // The suppression assertion's positive control: page 2 below opens on a
    // genuine boundary, so `continued` must be absent rather than always set.
    $props = groupedProps(
        groupedTable()
            ->groups([Group::make('status')])
            ->defaultGroup('status')
            ->paginationPageOptions([3]),
        Request::create('/rows', 'GET', ['per_page' => '3', 'page' => '2']),
    );

    expect($props['groups'])->toBe([
        ['key' => 'archived', 'title' => 'Status: archived', 'count' => 2],
    ]);
});

it('carries the collapse flags on the active group, where only one can be active', function () {
    $props = groupedProps(
        groupedTable()
            ->groups([Group::make('status')->collapsible()])
            ->defaultGroup('status')
            ->collapsedGroupsByDefault(),
    );

    expect($props['group'])->toBe([
        'key' => 'status',
        'collapsible' => true,
        'collapsedByDefault' => true,
    ]);

    // collapsedGroupsByDefault() alone says nothing: it is the group that decides
    // whether there is anything to collapse.
    expect(groupedProps(
        groupedTable()->groups([Group::make('status')])->defaultGroup('status')->collapsedGroupsByDefault(),
    )['group'])->toBe(['key' => 'status']);
});

it('reads the empty value as "off" after Laravel has turned it into null', function () {
    // A reader who turns grouping off on a table with a defaultGroup() stays grouped. Laravel's
    // global ConvertEmptyStringsToNull cleans the QUERY bag too, so the client's `group=`
    // reaches the table as a present key holding null.
    $request = Request::create('/rows', 'GET', ['group' => '']);
    (new ConvertEmptyStringsToNull)->handle($request, fn () => null);

    expect($request->query())->toBe(['group' => null]);

    $table = fn (): Table => groupedTable()->groups([Group::make('status')])->defaultGroup('status');

    expect(groupedProps($table(), $request))->not->toHaveKey('group')
        // Absent stays absent: the default group still opens the table.
        ->and(groupedProps($table(), Request::create('/rows')))->toHaveKey('group');
});

it('hides the selector without ungrouping the table', function () {
    $props = groupedProps(
        groupedTable()
            ->groups([Group::make('status')])
            ->defaultGroup('status')
            ->groupingSettingsHidden(),
    );

    expect($props)->not->toHaveKey('groupOptions')
        ->and($props['group'])->toBe(['key' => 'status'])
        ->and($props['groups'])->toHaveCount(2);
});

it('hides the direction control alone', function () {
    $props = groupedProps(
        groupedTable()->groups([Group::make('status')])->groupingDirectionSettingHidden(),
    );

    expect($props['groupDirectionHidden'])->toBeTrue()
        ->and($props['groupOptions'])->toHaveCount(1)
        ->and($props['translations'])->not->toHaveKey('sortDirection');
});

it('ships the grouping chrome only once a table declares groups', function () {
    $translations = groupedProps(groupedTable()->groups([Group::make('status')]))['translations'];

    expect($translations['group'])->toBe('Group')
        ->and($translations['groupBy'])->toBe('Group by')
        ->and($translations['groupNone'])->toBe('No grouping')
        // Interpolated client side, so the placeholder travels rather than a
        // resolved string: a page of toggles that all announce identically is
        // unusable, which is the same reasoning the copy chrome records.
        ->and($translations['groupCollapse'])->toBe('Toggle :title')
        ->and($translations['groupContinued'])->toBe(':title (continued)')
        ->and($translations)->not->toHaveKey('groupSelect');

    expect(groupedProps(groupedTable()->selectable()->groups([Group::make('status')]))['translations']['groupSelect'])
        ->toBe('Select all in :title');
});

it('namespaces the group parameter for a table that declares an identifier', function () {
    // Table identity costs nothing here: the parameter rides the same table state slice every
    // other one does.
    $props = groupedProps(
        groupedTable()
            ->queryStringIdentifier('tasks')
            ->groups([Group::make('status'), Group::make('name')]),
        Request::create('/rows', 'GET', ['tasks' => ['group' => '-status'], 'group' => 'name']),
    );

    expect($props['group'])->toBe(['key' => 'status', 'direction' => 'desc']);
});

it('groups a records() table from its declared default, with no request to read', function () {
    $props = groupedProps(
        Table::make('rows')
            ->records([
                ['_key' => '1', 'name' => 'One', 'status' => 'active'],
                ['_key' => '2', 'name' => 'Two', 'status' => 'active'],
                ['_key' => '3', 'name' => 'Three', 'status' => 'archived'],
            ])
            ->columns([TextColumn::make('name'), TextColumn::make('status')])
            ->groups([Group::make('status')])
            ->defaultGroup('status'),
    );

    expect($props['group'])->toBe(['key' => 'status'])
        ->and($props['groups'])->toBe([
            ['key' => 'active', 'title' => 'Status: active', 'count' => 2],
            ['key' => 'archived', 'title' => 'Status: archived', 'count' => 1],
        ]);
});

it('refuses two groups sharing an id', function () {
    expect(fn (): Table => groupedTable()->groups([Group::make('status'), Group::make('status')->column('name')]))
        ->toThrow(InvalidArgumentException::class, 'declared twice');
});

it('refuses an empty groups list', function () {
    expect(fn (): Table => groupedTable()->groups([]))
        ->toThrow(InvalidArgumentException::class, 'at least one group');
});

it('refuses a default group nobody declared, where v5 invents one', function () {
    // v5's getDefaultGroup() builds an ad-hoc Group for an unrecognised id, so a
    // typo silently groups by a column the selector can never offer and the reader
    // can never get back to.
    expect(fn () => groupedProps(groupedTable()->groups([Group::make('status')])->defaultGroup('stauts')))
        ->toThrow(InvalidArgumentException::class, 'names no declared group');
});

it('checks the default group against the declared ones at serialization, so either call may come first', function () {
    $declaredAfter = groupedProps(groupedTable()->defaultGroup('status')->groups([Group::make('status')]));
    $declaredBefore = groupedProps(groupedTable()->groups([Group::make('status')])->defaultGroup('status'));

    expect($declaredAfter['group'])->toBe(['key' => 'status'])
        ->and($declaredAfter['groups'])->toBe($declaredBefore['groups']);

    // A default group with nothing declared is refused where it serializes, naming groups().
    expect(fn () => groupedProps(groupedTable()->defaultGroup('status')))
        ->toThrow(InvalidArgumentException::class, 'the table declares none');
});

it('takes bare strings in groups() as v5 does, each the group of that id', function () {
    $props = groupedProps(groupedTable()->groups(['status', Group::make('owner.name')->label('Owner')])->defaultGroup('status'));

    expect($props['groupOptions'])->toBe([
        ['value' => 'status', 'label' => 'Status'],
        ['value' => 'owner.name', 'label' => 'Owner'],
    ])
        ->and($props['group'])->toBe(['key' => 'status']);

    expect(fn () => groupedTable()->groups(['status', Group::make('status')]))
        ->toThrow(InvalidArgumentException::class, 'declared twice')
        ->and(fn () => groupedTable()->groups(['']))
        ->toThrow(InvalidArgumentException::class, 'non-empty id');
});

it('runs the default group in the direction defaultGroup() was given', function () {
    $ascending = groupedProps(groupedTable()->groups(['status'])->defaultGroup('status'));
    $descending = groupedProps(groupedTable()->groups(['status'])->defaultGroup('status', 'DESC'));

    expect($ascending['group'])->toBe(['key' => 'status'])
        ->and(array_column($ascending['groups'], 'key'))->toBe(['active', 'archived'])
        ->and($descending['group'])->toBe(['key' => 'status', 'direction' => 'desc'])
        ->and(array_column($descending['groups'], 'key'))->toBe(['archived', 'active']);

    // The reader's own choice still wins over the declared default.
    $picked = groupedProps(
        groupedTable()->groups(['status'])->defaultGroup('status', 'desc'),
        Request::create('/rows', 'GET', ['group' => 'status']),
    );

    expect($picked['group'])->toBe(['key' => 'status']);

    expect(fn () => groupedTable()->groups(['status'])->defaultGroup('status', 'sideways'))
        ->toThrow(InvalidArgumentException::class, 'not one of asc, desc');
});

it('refuses an empty group id and an empty group column', function () {
    expect(fn (): Group => Group::make(' '))
        ->toThrow(InvalidArgumentException::class, 'non-empty id');

    expect(fn (): Group => Group::make('status')->column(''))
        ->toThrow(InvalidArgumentException::class, 'empty column');
});

it('refuses to group through a to-many relation, which has no one value per row', function () {
    // Inherited from the relation-path sort guard rather than re-implemented, which shows the
    // group order rides the existing seam.
    expect(fn (): array => groupedProps(
        Table::make('rows')
            ->query(GroupOwner::query())
            ->columns([TextColumn::make('name')])
            ->groups([Group::make('rows.name')])
            ->defaultGroup('rows.name'),
    ))->toThrow(InvalidArgumentException::class);
});

it('refuses grouping in columns-layout mode, where there is no row to head', function () {
    // v5 does group in its content-grid branch, and its header there is a bare div sitting as a
    // direct child of a role="list" beside the role="listitem" records, which axe reads as
    // aria-required-children. Doing it correctly is a heading plus a nested list per group,
    // which is a second rendering of the feature rather than a flag.
    expect(fn (): array => groupedProps(
        Table::make('rows')
            ->query(GroupedRow::query())
            ->columns([Stack::make([TextColumn::make('name')])])
            ->groups([Group::make('status')]),
    ))->toThrow(InvalidArgumentException::class, 'no row to put a group header between');
});

/**
 * Group::date(): the key folds to a day and the title formats. v5 has two more `isDate()`
 * branches: `groupByRaw("date(col)")` serves per-group aggregates and `whereDate()` serves a
 * group scope.
 *
 * The title reuses the shared date display vocabulary, extracted to a support class that
 * records why its bound travels.
 */
describe('Group::date() (ADR-0094)', function (): void {
    it('folds a datetime column to its day, where a plain group splits every row', function () {
        $dated = groupedProps(
            groupedTable()->groups([Group::make('published_at')->date()])->defaultGroup('published_at'),
        );

        $plain = groupedProps(
            groupedTable()->groups([Group::make('published_at')])->defaultGroup('published_at'),
        );

        // Three groups over five rows against five distinct timestamps. The
        // null sorts first, which is the column order rather than anything
        // date() does.
        expect(array_column($dated['groups'], 'key'))->toBe(['', '2026-03-04', '2026-03-05'])
            ->and(array_column($dated['groups'], 'count'))->toBe([1, 2, 2])
            ->and($plain['groups'])->toHaveCount(5);
    });

    // A cast attribute is a Carbon, so the key resolver must fold the day before refusing anything
    // non-scalar, or every row of a real model lands in the blank group.
    it('folds a CAST datetime to its day, as it folds a raw string', function () {
        $props = groupedProps(
            Table::make('rows')
                ->query(CastGroupedRow::query())
                ->columns([TextColumn::make('name')])
                ->groups([Group::make('published_at')->date()])
                ->defaultGroup('published_at'),
        );

        expect(array_column($props['groups'], 'key'))->toBe(['', '2026-03-04', '2026-03-05'])
            ->and(array_column($props['groups'], 'count'))->toBe([1, 2, 2]);
    });

    it('formats the header title through the shared display vocabulary', function () {
        $props = groupedProps(
            groupedTable()
                ->groups([Group::make('published_at')->date('l j F Y')])
                ->defaultGroup('published_at'),
        );

        expect($props['groups'][1]['title'])->toBe('Published at: Wednesday 4 March 2026');
    });

    it('leaves the key its own ISO day when no format was named', function () {
        $props = groupedProps(
            groupedTable()->groups([Group::make('published_at')->date()])->defaultGroup('published_at'),
        );

        expect($props['groups'][1]['title'])->toBe('Published at: 2026-03-04')
            ->and($props['groups'][1]['key'])->toBe('2026-03-04');
    });

    it('refuses a token the shared vocabulary does not carry', function () {
        expect(fn () => Group::make('published_at')->date('U'))
            ->toThrow(InvalidArgumentException::class, 'is not supported');
    });

    // The positive control: a non-date group is untouched by any of this.
    it('leaves a plain group\'s key and title exactly where they were', function () {
        $props = groupedProps(
            groupedTable()->groups([Group::make('status')])->defaultGroup('status'),
        );

        expect(array_column($props['groups'], 'key'))->toBe(['active', 'archived']);
    });
});

enum GroupedRowStatus: string implements HasLabel
{
    case Active = 'active';
    case Archived = 'archived';

    public function getLabel(): string
    {
        return $this === self::Active ? 'In stock' : 'Retired';
    }
}

class EnumGroupedRow extends GroupedRow
{
    protected $casts = ['status' => GroupedRowStatus::class];
}

it('titles a group over an enum cast with the case label, keyed by the stored value, as v5 does', function () {
    $props = groupedProps(
        Table::make('rows')->query(EnumGroupedRow::query())->columns([TextColumn::make('status')])
            ->groups([Group::make('status'), Group::make('by-closure')->column('status')->getTitleFromRecordUsing(fn (EnumGroupedRow $record): GroupedRowStatus => $record->status)])
            ->defaultGroup('status'),
    );

    expect($props['groups'])->toBe([
        ['key' => 'active', 'title' => 'Status: In stock', 'count' => 3],
        ['key' => 'archived', 'title' => 'Status: Retired', 'count' => 2],
    ]);

    $byClosure = groupedProps(
        Table::make('rows')->query(EnumGroupedRow::query())->columns([TextColumn::make('status')])
            ->groups([Group::make('by-closure')->column('status')->titlePrefixedWithLabel(false)->getTitleFromRecordUsing(fn (EnumGroupedRow $record): GroupedRowStatus => $record->status)])
            ->defaultGroup('by-closure'),
    );

    expect(array_column($byClosure['groups'], 'title'))->toBe(['In stock', 'Retired']);
});
