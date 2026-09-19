<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/**
 * Relationship aggregate columns (ADR-0084). A real model on in-memory sqlite,
 * because the whole capability is which SQL the table's one builder carries:
 * asserting a stored property would pass on an aggregate that never reached a
 * query.
 */
class AggregateSquad extends Model
{
    protected $table = 'aggregate_squads';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<AggregateMission, $this> */
    public function missions(): HasMany
    {
        return $this->hasMany(AggregateMission::class, 'squad_id');
    }
}

class AggregateMission extends Model
{
    protected $table = 'aggregate_missions';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('aggregate_squads', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('aggregate_missions', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('squad_id');
        $table->integer('hours');
        $table->boolean('flown');
    });

    AggregateSquad::insert([
        ['name' => 'Apollo'],
        ['name' => 'Borealis'],
        ['name' => 'Cassini'],
    ]);

    AggregateMission::insert([
        ['squad_id' => 1, 'hours' => 4, 'flown' => true],
        ['squad_id' => 1, 'hours' => 6, 'flown' => true],
        ['squad_id' => 1, 'hours' => 2, 'flown' => false],
        ['squad_id' => 2, 'hours' => 9, 'flown' => true],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('aggregate_missions');
    Schema::dropIfExists('aggregate_squads');
});

/** The serialized rows of a table, given a request. */
function aggregateRows(Table $table, Request $request = new Request): array
{
    app()->instance('request', $request);

    return $table->toNode()['props']['rows'];
}

function aggregateTable(array $columns): Table
{
    return Table::make('squads')->query(AggregateSquad::query())->columns($columns);
}

// ---- the capability: an aggregate declared on a column reaches that cell ----

it('puts a relationship count in the cell the column names', function () {
    $rows = aggregateRows(aggregateTable([
        TextColumn::make('name'),
        TextColumn::make('missions_count')->counts('missions'),
    ]));

    expect(array_column($rows, 'missions_count'))->toBe([3, 1, 0]);
});

it('never invents the attribute without the setter, which is what makes the test above mean anything', function () {
    // The negative control for every assertion in this file: the same column
    // key on the same model with no counts() call resolves to nothing, so a
    // passing assertion above cannot be an accessor of the same name.
    $rows = aggregateRows(aggregateTable([
        TextColumn::make('name'),
        TextColumn::make('missions_count'),
    ]));

    expect(array_column($rows, 'missions_count'))->toBe([null, null, null]);
});

it('narrows a count through the array form the live consumer uses', function () {
    $rows = aggregateRows(aggregateTable([
        TextColumn::make('missions_count')->counts([
            'missions' => fn (Builder $query): Builder => $query->where('flown', true),
        ]),
    ]));

    // Apollo flew two of its three; Borealis flew its one.
    expect(array_column($rows, 'missions_count'))->toBe([2, 1, 0]);
});

it('lands every one of v5s six aggregates under Laravels own alias', function () {
    $rows = aggregateRows(aggregateTable([
        TextColumn::make('missions_count')->counts('missions'),
        TextColumn::make('missions_exists')->exists('missions'),
        TextColumn::make('missions_avg_hours')->avg('missions', 'hours'),
        TextColumn::make('missions_max_hours')->max('missions', 'hours'),
        TextColumn::make('missions_min_hours')->min('missions', 'hours'),
        TextColumn::make('missions_sum_hours')->sum('missions', 'hours'),
    ]));

    expect($rows[0])->toMatchArray([
        'missions_count' => 3,
        'missions_exists' => true,
        'missions_avg_hours' => 4.0,
        'missions_max_hours' => 6,
        'missions_min_hours' => 2,
        'missions_sum_hours' => 12,
    ]);
});

// ---- the interaction the gap map sized the whole row on ----

it('summarizes an aggregate column, because the footer reads the same builder', function () {
    $table = aggregateTable([
        TextColumn::make('name'),
        TextColumn::make('missions_count')->counts('missions')->summarize(Sum::make()),
    ]);

    app()->instance('request', new Request);

    expect($table->toNode()['props']['summaries'][0]['values']['missions_count'])->toBe('4');
});

it('sorts by an aggregate column, because the alias is in the outer select', function () {
    $table = fn (): Table => aggregateTable([
        TextColumn::make('name'),
        TextColumn::make('missions_count')->counts('missions')->sortable(),
    ]);

    $ascending = array_column(aggregateRows($table(), new Request(['sort' => 'missions_count'])), 'missions_count');
    $descending = array_column(aggregateRows($table(), new Request(['sort' => '-missions_count'])), 'missions_count');

    expect($ascending)->toBe([0, 1, 3])
        ->and($descending)->toBe([3, 1, 0]);
});

// ---- the guard v5 does not have ----

it('refuses a column key that cannot receive the aggregate, naming the key Laravel will write', function () {
    expect(fn () => TextColumn::make('mission_count')->counts('missions'))
        ->toThrow(InvalidArgumentException::class, 'missions_count');
});

it('accepts the agreeing key, so the guard above is not refusing everything', function () {
    expect(TextColumn::make('missions_avg_hours')->avg('missions', 'hours'))
        ->toBeInstanceOf(TextColumn::class);
});

// ---- the seam: an author-hidden column costs no sub-select ----

it('applies no aggregate for a column the author hid, matching v5s visible-columns gate', function () {
    $table = aggregateTable([
        TextColumn::make('name'),
        TextColumn::make('missions_count')->counts('missions')->hidden(),
    ]);

    app()->instance('request', new Request);

    expect($table->toNode()['props']['rows'][0])->not->toHaveKey('missions_count');
});
