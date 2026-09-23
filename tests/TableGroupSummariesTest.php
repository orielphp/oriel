<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\Summarizers\Average;
use Oriel\Oriel\Schema\Columns\Summarizers\Range;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\Summarizers\Summarizer;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/*
 * ADR-0097 D3: per-group summary rows. The claims are about SQL (one grouped
 * query, whole-group totals, what a stored key means), so they run on a real
 * in-memory sqlite model rather than on records().
 */
class SummaryGroupRow extends Model
{
    protected $table = 'summary_group_rows';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['done' => 'boolean', 'published_at' => 'datetime'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(SummaryGroupOwner::class, 'owner_id');
    }
}

class SummaryGroupOwner extends Model
{
    protected $table = 'summary_group_owners';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['active' => 'boolean'];
}

/** The review's shapes (ADR-0097 D3): a JSON column, a count alias, an accessor reading a sibling. */
class SummaryGroupShapedRow extends SummaryGroupRow
{
    protected $casts = ['meta' => 'array'];

    public function tasks(): HasMany
    {
        return $this->hasMany(SummaryGroupTask::class, 'row_id');
    }

    protected function kindLabel(): Attribute
    {
        return Attribute::make(get: fn (mixed $value, array $attributes): string => $attributes['status'].':'.$value);
    }
}

/** A legacy getXAttribute accessor, the other half of what counts as one. */
class SummaryGroupLegacyAccessorRow extends SummaryGroupRow
{
    public function getStatusAttribute(?string $value): string
    {
        return strtoupper((string) $value);
    }
}

class SummaryGroupTask extends Model
{
    protected $table = 'summary_group_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('summary_group_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->boolean('active')->nullable();
    });

    Schema::create('summary_group_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('row_id');
    });

    Schema::create('summary_group_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status')->nullable();
        $table->foreignId('owner_id')->nullable();
        $table->integer('budget');
        $table->boolean('done')->nullable();
        $table->dateTime('published_at')->nullable();
        $table->json('meta')->nullable();
        $table->string('kind_label')->nullable();
    });

    SummaryGroupOwner::insert([['id' => 1, 'name' => 'Ada', 'active' => true], ['id' => 2, 'name' => 'Zoe', 'active' => false]]);

    SummaryGroupRow::insert([
        ['id' => 1, 'name' => 'A1', 'status' => 'active', 'owner_id' => 1, 'budget' => 10, 'done' => true, 'published_at' => '2026-03-04 09:00:00'],
        ['id' => 2, 'name' => 'A2', 'status' => 'active', 'owner_id' => 2, 'budget' => 20, 'done' => false, 'published_at' => '2026-03-04 17:00:00'],
        ['id' => 3, 'name' => 'A3', 'status' => 'active', 'owner_id' => null, 'budget' => 30, 'done' => true, 'published_at' => '2026-03-05 08:00:00'],
        ['id' => 4, 'name' => 'P1', 'status' => 'planned', 'owner_id' => 1, 'budget' => 5, 'done' => false, 'published_at' => '2026-03-05 20:00:00'],
        ['id' => 5, 'name' => 'P2', 'status' => 'planned', 'owner_id' => 2, 'budget' => 7, 'done' => true, 'published_at' => null],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('summary_group_rows');
    Schema::dropIfExists('summary_group_owners');
    Schema::dropIfExists('summary_group_tasks');
});

function summaryGroupTable(string $group = 'status', ?Group $declared = null): Table
{
    return Table::make('rows')
        ->query(SummaryGroupRow::query())
        ->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('budget')->summarize(Sum::make()),
        ])
        ->groups([$declared ?? Group::make($group)])
        ->defaultGroup($declared?->getId() ?? $group);
}

/**
 * @return list<array<string, mixed>>
 */
function summaryGroups(Table $table, string $query = ''): array
{
    app()->instance('request', Request::create('/rows'.($query === '' ? '' : '?'.$query)));

    return $table->toNode()['props']['groups'];
}

/**
 * @return array<string, mixed>
 */
function summaryByKey(array $groups): array
{
    $byKey = [];

    foreach ($groups as $group) {
        $byKey[$group['key']] = $group['summary']['values'] ?? null;
    }

    return $byKey;
}

it('adds one summary row per group, headed with the group title', function () {
    $groups = summaryGroups(summaryGroupTable());

    expect($groups[0]['summary'])->toBe(['heading' => 'Status: active summary', 'values' => ['budget' => '60']])
        ->and($groups[1]['summary'])->toBe(['heading' => 'Status: planned summary', 'values' => ['budget' => '12']]);
});

it('runs ONE grouped query however many groups the page holds', function (string $group, int $expectedGroups) {
    $grouped = 0;

    DB::listen(function ($query) use (&$grouped): void {
        if (str_contains($query->sql, 'oriel_group_summary')) {
            $grouped++;
        }
    });

    $groups = summaryGroups(summaryGroupTable($group));

    expect($groups)->toHaveCount($expectedGroups)
        ->and(array_filter(array_column($groups, 'summary')))->toHaveCount($expectedGroups)
        ->and($grouped)->toBe(1);
})->with([
    'two groups' => ['status', 2],
    'five groups' => ['name', 5],
]);

it('costs the same number of queries for two groups as for five', function () {
    // One running counter, each render read as a delta of it.
    $total = 0;
    DB::listen(function () use (&$total): void {
        $total++;
    });

    summaryGroups(summaryGroupTable('status'));
    $two = $total;
    summaryGroups(summaryGroupTable('name'));
    $five = $total - $two;

    expect(count(summaryGroups(summaryGroupTable('name'))))->toBe(5)
        ->and($five)->toBe($two);
});

it('totals a group across every page, where the page alone could not', function () {
    $table = summaryGroupTable()->paginationPageOptions([2])->defaultPaginationPageOption(2);

    $first = summaryGroups($table, 'page=1');
    $second = summaryGroups($table, 'page=2');

    // Page 1 holds A1, A2: the active group continues, so no row yet.
    expect($first)->toHaveCount(1)
        ->and($first[0])->not->toHaveKey('summary');

    // Page 2 holds A3 (continued) then P1: the active total is ALL THREE rows,
    // 60, where the page's own active row is 30.
    expect($second[0]['continued'] ?? false)->toBeTrue()
        ->and($second[0]['summary']['values'])->toBe(['budget' => '60'])
        // P1's group continues onto page 3, so it waits too.
        ->and($second[1])->not->toHaveKey('summary');
});

it('narrows each group summary by the search and filters, as the rows are', function () {
    $table = summaryGroupTable()->filters([SelectFilter::make('owner')->attribute('owner_id')->options(['1' => 'Ada', '2' => 'Zoe'])]);

    expect(summaryByKey(summaryGroups($table, 'filter[owner][value]=1')))->toBe(['active' => ['budget' => '10'], 'planned' => ['budget' => '5']])
        ->and(summaryByKey(summaryGroups($table, 'search=A')))->toBe(['active' => ['budget' => '60']]);
});

it('groups through a relation path, with the blank owner as its own group', function () {
    expect(summaryByKey(summaryGroups(summaryGroupTable('owner.name'))))
        ->toBe(['' => ['budget' => '30'], 'Ada' => ['budget' => '15'], 'Zoe' => ['budget' => '27']]);
});

it('keys a boolean cast the way a row does, false as the blank key', function () {
    expect(summaryByKey(summaryGroups(summaryGroupTable('done'))))
        ->toBe(['' => ['budget' => '25'], '1' => ['budget' => '47']]);
});

it('keys a date group by the day, on a cast datetime', function () {
    expect(summaryByKey(summaryGroups(summaryGroupTable(declared: Group::make('published_at')->date()))))
        ->toBe(['' => ['budget' => '7'], '2026-03-04' => ['budget' => '30'], '2026-03-05' => ['budget' => '35']]);
});

it('merges stored values that share one key by re-reading that group, not by adding', function () {
    SummaryGroupRow::query()->whereKey(4)->update(['status' => null]);
    SummaryGroupRow::query()->whereKey(5)->update(['status' => '']);

    $scoped = 0;

    DB::listen(function ($query) use (&$scoped): void {
        if (str_contains($query->sql, 'oriel_group_summary') && str_contains($query->sql, 'is null')) {
            $scoped++;
        }
    });

    $table = Table::make('rows')
        ->query(SummaryGroupRow::query())
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Average::make())])
        ->groups([Group::make('status')])
        ->defaultGroup('status');

    // The blank group is NULL (5) and '' (7): its average is 6, which adding two
    // per-value averages could never produce.
    expect(summaryByKey(summaryGroups($table)))->toBe(['' => ['budget' => '6'], 'active' => ['budget' => '20']])
        ->and($scoped)->toBe(1);
});

it('keeps a Range inside the one grouped select', function () {
    $queries = [];

    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $table = Table::make('rows')
        ->query(SummaryGroupRow::query())
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Range::make())])
        ->groups([Group::make('status')])
        ->defaultGroup('status');

    expect(summaryByKey(summaryGroups($table)))->toBe(['active' => ['budget' => '10 - 30'], 'planned' => ['budget' => '5 - 7']])
        ->and(count(array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'oriel_group_summary'))))->toBe(1);
});

it('runs a using() summarizer once per group on the page, scoped to that group', function () {
    $runs = [];

    $table = Table::make('rows')
        ->query(SummaryGroupRow::query())
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize(Summarizer::make()->label('Top')->using(function (Builder $query) use (&$runs): mixed {
                $runs[] = true;

                return $query->max('budget');
            })),
        ])
        ->groups([Group::make('status')])
        ->defaultGroup('status')
        ->summaries(page: false, all: false);

    expect(summaryByKey(summaryGroups($table)))->toBe([
        'active' => ['budget' => [['label' => 'Top', 'value' => '30']]],
        'planned' => ['budget' => [['label' => 'Top', 'value' => '7']]],
    ])->and($runs)->toHaveCount(2);
});

it('agrees with the records() source over the same rows', function () {
    $records = SummaryGroupRow::query()->orderBy('status')->get()
        ->map(fn (SummaryGroupRow $row): array => ['_key' => (string) $row->id, 'name' => $row->name, 'status' => $row->status, 'budget' => $row->budget])
        ->all();

    $static = Table::make('rows')
        ->records($records)
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Sum::make())])
        ->groups([Group::make('status')])
        ->defaultGroup('status');

    expect(summaryByKey(summaryGroups($static)))->toBe(summaryByKey(summaryGroups(summaryGroupTable())));
});

it('adds no summary on a table with nothing summarized, and still does with the footer off', function () {
    $plain = Table::make('rows')
        ->query(SummaryGroupRow::query())
        ->columns([TextColumn::make('name')])
        ->groups([Group::make('status')])
        ->defaultGroup('status');

    expect(summaryGroups($plain)[0])->not->toHaveKey('summary');

    // v5 gates group rows on a summarizer existing, not on summaries().
    app()->instance('request', Request::create('/rows'));
    $props = summaryGroupTable()->summaries(page: false, all: false)->toNode()['props'];

    expect($props)->not->toHaveKey('summaries')
        ->and($props['groups'][0]['summary']['values'])->toBe(['budget' => '60']);
});

it('refuses a key closure on a summarized query table, and allows it on records()', function () {
    $closure = Group::make('status')->getKeyFromRecordUsing(fn ($record): string => strtoupper((string) $record['status']));

    expect(fn () => summaryGroups(summaryGroupTable(declared: $closure)))
        ->toThrow(InvalidArgumentException::class, 'The group "status" derives its key with getKeyFromRecordUsing()');

    $static = Table::make('rows')
        ->records([['_key' => '1', 'name' => 'A', 'status' => 'x', 'budget' => 3], ['_key' => '2', 'name' => 'B', 'status' => 'x', 'budget' => 4]])
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Sum::make())])
        ->groups([Group::make('status')->getKeyFromRecordUsing(fn ($record): string => strtoupper((string) $record['status']))])
        ->defaultGroup('status');

    expect(summaryByKey(summaryGroups($static)))->toBe(['X' => ['budget' => '7']]);
});

/*
 * The review's findings (2026-09-23), each reproduced here before it was fixed:
 * a group key read off anything but a plain base-table column, or normalised
 * any way but the way a row's own key is, broke the summary.
 */
describe('group keys that are not plain base-table columns (ADR-0097 D3 review)', function (): void {
    function shapedTable(string $group, ?Group $declared = null, ?Closure $query = null): Table
    {
        return Table::make('rows')
            ->query(($query ?? fn (Builder $q): Builder => $q)(SummaryGroupShapedRow::query()))
            ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Sum::make())])
            ->groups([$declared ?? Group::make($group)])
            ->defaultGroup($declared?->getId() ?? $group);
    }

    beforeEach(function (): void {
        SummaryGroupRow::query()->whereKey(1)->update(['meta' => json_encode(['flag' => true, 'day' => '2026-03-04 09:00:00']), 'kind_label' => 'x']);
        SummaryGroupRow::query()->whereKey(2)->update(['meta' => json_encode(['flag' => false, 'day' => '2026-03-04 17:00:00']), 'kind_label' => 'x']);
        SummaryGroupRow::query()->whereKey(3)->update(['meta' => json_encode(['flag' => true, 'day' => '2026-03-05 08:00:00']), 'kind_label' => 'y']);
        SummaryGroupRow::query()->whereKey(4)->update(['meta' => json_encode(['flag' => false, 'day' => '2026-03-05 20:00:00']), 'kind_label' => 'y']);
        SummaryGroupRow::query()->whereKey(5)->update(['meta' => json_encode(['flag' => true, 'day' => '2026-03-06 10:00:00']), 'kind_label' => 'x']);
        SummaryGroupTask::insert([['row_id' => 1], ['row_id' => 2], ['row_id' => 2]]);
    });

    it('groups by a count alias, which is no column of the table', function () {
        expect(summaryByKey(summaryGroups(shapedTable('tasks_count', query: fn (Builder $q): Builder => $q->withCount('tasks')))))
            ->toBe(['0' => ['budget' => '42'], '1' => ['budget' => '10'], '2' => ['budget' => '20']]);
    });

    it('groups a JSON path by its day', function () {
        expect(summaryByKey(summaryGroups(shapedTable('meta.day', Group::make('meta.day')->date()))))
            ->toBe(['2026-03-04' => ['budget' => '30'], '2026-03-05' => ['budget' => '35'], '2026-03-06' => ['budget' => '7']]);
    });

    it('keys a JSON boolean the way the row does, false as the blank group', function () {
        expect(summaryByKey(summaryGroups(shapedTable('meta.flag'))))
            ->toBe(['' => ['budget' => '25'], '1' => ['budget' => '47']]);
    });

    // An accessor reading a sibling makes 'x' two keys ('active:x', 'planned:x')
    // that one GROUP BY row cannot tell apart, so it is refused like a key
    // closure; the same column without the accessor groups fine.
    it('refuses an accessor on the group column, and groups the stored column without one', function () {
        expect(fn () => summaryGroups(shapedTable('kind_label')))
            ->toThrow(InvalidArgumentException::class, 'reads "kind_label" through an accessor on SummaryGroupShapedRow')
            ->and(fn () => summaryGroups(Table::make('rows')
                ->query(SummaryGroupLegacyAccessorRow::query())
                ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Sum::make())])
                ->groups([Group::make('status')])
                ->defaultGroup('status')))
            ->toThrow(InvalidArgumentException::class, 'reads "status" through an accessor on SummaryGroupLegacyAccessorRow')
            ->and(summaryByKey(summaryGroups(summaryGroupTable('kind_label'))))
            ->toBe(['x' => ['budget' => '37'], 'y' => ['budget' => '35']]);
    });

    it('keys a relation path through the related model\'s cast', function () {
        // Owner 2 is inactive (false) and row 3 has no owner: the row path puts
        // both in the blank group, so its total is 20 + 7 + 30.
        expect(summaryByKey(summaryGroups(summaryGroupTable('owner.active'))))
            ->toBe(['' => ['budget' => '57'], '1' => ['budget' => '15']]);
    });

    it('works on a connection with a table prefix', function () {
        config()->set('database.connections.summary_prefixed', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'app_']);

        Schema::connection('summary_prefixed')->create('summary_group_rows', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->integer('budget');
            $table->dateTime('published_at')->nullable();
        });

        $model = new class extends Model
        {
            protected $connection = 'summary_prefixed';

            protected $table = 'summary_group_rows';

            protected $guarded = [];

            public $timestamps = false;
        };

        $model::query()->insert([
            ['name' => 'a', 'budget' => 1, 'published_at' => '2026-03-04 09:00:00'],
            ['name' => 'b', 'budget' => 10, 'published_at' => '2026-03-04 18:00:00'],
            ['name' => 'c', 'budget' => 100, 'published_at' => '2026-03-05 09:00:00'],
        ]);

        $table = Table::make('rows')
            ->query($model::query())
            ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Sum::make())])
            ->groups([Group::make('published_at')->date()])
            ->defaultGroup('published_at');

        expect(summaryByKey(summaryGroups($table)))->toBe(['2026-03-04' => ['budget' => '11'], '2026-03-05' => ['budget' => '100']]);
    });

    it('gives a key that recurs later on the page its row only on its LAST run', function () {
        $static = Table::make('rows')
            ->records([
                ['_key' => '1', 'name' => 'A', 'status' => 'a', 'budget' => 1],
                ['_key' => '2', 'name' => 'B', 'status' => 'b', 'budget' => 10],
                ['_key' => '3', 'name' => 'C', 'status' => 'a', 'budget' => 100],
            ])
            ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Sum::make())])
            ->groups([Group::make('status')])
            ->defaultGroup('status');

        $groups = summaryGroups($static);

        expect(array_column($groups, 'key'))->toBe(['a', 'b', 'a'])
            ->and($groups[0])->not->toHaveKey('summary')
            ->and($groups[1]['summary']['values'])->toBe(['budget' => '10'])
            ->and($groups[2]['summary']['values'])->toBe(['budget' => '101']);
    });
});
