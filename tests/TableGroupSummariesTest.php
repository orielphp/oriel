<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
}

beforeEach(function () {
    Schema::create('summary_group_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('summary_group_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status')->nullable();
        $table->foreignId('owner_id')->nullable();
        $table->integer('budget');
        $table->boolean('done')->nullable();
        $table->dateTime('published_at')->nullable();
    });

    SummaryGroupOwner::insert([['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Zoe']]);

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
