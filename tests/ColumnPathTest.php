<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/**
 * Dot-path column keys (ADR-0035 amendment, DB2). A real model on in-memory
 * sqlite, because the whole point of the query half is that the path compiles
 * to `json_extract` through Laravel's own grammar; a mock would prove the
 * translation and not the SQL.
 */
class PathEnvelope extends Model
{
    protected $table = 'path_envelopes';

    protected $guarded = [];

    public $timestamps = false;

    /** @var array<string, string> */
    protected $casts = ['data' => 'array'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(PathOwner::class, 'owner_id');
    }
}

class PathOwner extends Model
{
    protected $table = 'path_owners';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('path_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('path_envelopes', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('owner_id')->nullable();
        $table->text('data');
    });

    PathOwner::insert([['id' => 1, 'name' => 'Ada']]);

    PathEnvelope::insert([
        ['id' => 1, 'owner_id' => 1, 'data' => json_encode(['title' => 'Backup finished', 'meta' => ['status' => 'success']])],
        ['id' => 2, 'owner_id' => 1, 'data' => json_encode(['title' => 'Adapter drift', 'meta' => ['status' => 'warning']])],
        ['id' => 3, 'owner_id' => null, 'data' => json_encode(['title' => 'Zephyr queued'])],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('path_envelopes');
    Schema::dropIfExists('path_owners');
});

/** @return list<array<string, mixed>> The serialized rows of a table. */
function pathRows(Table $table, Request $request = new Request): array
{
    app()->instance('request', $request);

    return $table->toNode()['props']['rows'];
}

it('reads a dot path out of a cast JSON attribute', function () {
    $rows = pathRows(
        Table::make('envelopes')
            ->query(PathEnvelope::query()->orderBy('id'))
            ->columns([TextColumn::make('data.title')])
    );

    expect(array_column($rows, 'data.title'))->toBe(['Backup finished', 'Adapter drift', 'Zephyr queued']);
});

it('walks past the first segment into a nested key', function () {
    $rows = pathRows(
        Table::make('envelopes')
            ->query(PathEnvelope::query()->orderBy('id'))
            ->columns([TextColumn::make('data.meta.status')])
    );

    // The third row's payload has no meta at all: a missing path is null, not
    // an error, matching every other absent cell value.
    expect(array_column($rows, 'data.meta.status'))->toBe(['success', 'warning', null]);
});

it('reads a dot path across a relation, which is display only', function () {
    $rows = pathRows(
        Table::make('envelopes')
            ->query(PathEnvelope::query()->with('owner')->orderBy('id'))
            ->columns([TextColumn::make('owner.name')])
    );

    expect(array_column($rows, 'owner.name'))->toBe(['Ada', 'Ada', null]);
});

it('leaves a flat key on the exact getAttribute call it always had', function () {
    // The regression that matters: every column that has ever shipped must
    // serialize byte-identically, so a flat key never enters the path road.
    $rows = pathRows(
        Table::make('envelopes')
            ->query(PathEnvelope::query()->orderBy('id'))
            ->columns([TextColumn::make('id')])
    );

    expect(array_column($rows, 'id'))->toBe([1, 2, 3]);
});

it('sorts a JSON path by compiling it to the arrow form', function () {
    $request = Request::create('/envelopes', 'GET', ['sort' => 'data.title', 'direction' => 'asc']);

    $rows = pathRows(
        Table::make('envelopes')
            ->query(PathEnvelope::query())
            ->columns([TextColumn::make('data.title')->sortable()]),
        $request,
    );

    // Alphabetical by the extracted title, which is only possible if the path
    // reached json_extract rather than a two-part column name.
    expect(array_column($rows, 'data.title'))->toBe(['Adapter drift', 'Backup finished', 'Zephyr queued']);
});

it('searches a JSON path by compiling it to the arrow form', function () {
    $request = Request::create('/envelopes', 'GET', ['search' => 'drift']);

    $rows = pathRows(
        Table::make('envelopes')
            ->query(PathEnvelope::query())
            ->columns([TextColumn::make('data.title')->searchable()]),
        $request,
    );

    expect(array_column($rows, 'data.title'))->toBe(['Adapter drift']);
});

it('refuses to sort a path whose head the model does not cast as JSON', function () {
    $table = Table::make('envelopes')
        ->query(PathEnvelope::query())
        ->columns([TextColumn::make('owner.name')->sortable()]);

    // Refused on the render path, not on the first reader who clicks the header,
    // so a misconfigured table fails on its first request.
    expect(fn () => pathRows($table))
        ->toThrow(InvalidArgumentException::class, 'can be displayed but not sorted or searched');
});

it('refuses to search a path whose head the model does not cast as JSON', function () {
    $table = Table::make('envelopes')
        ->query(PathEnvelope::query())
        ->columns([TextColumn::make('owner.name')->searchable()]);

    expect(fn () => pathRows($table))
        ->toThrow(InvalidArgumentException::class, PathEnvelope::class);
});

it('keeps refusing to summarize any path, through the guard that already existed', function () {
    $table = Table::make('envelopes')
        ->query(PathEnvelope::query())
        ->columns([
            TextColumn::make('id'),
            TextColumn::make('data.title')->summarize(Sum::make()),
        ]);

    // AggregateExpression::identifier() anticipated "a dotted relation path" by
    // name, and it still owns this: summaries compose SQL rather than binding
    // it, and a JSON aggregate answers differently per driver.
    expect(fn () => pathRows($table))
        ->toThrow(InvalidArgumentException::class, 'must be a plain identifier');
});

it('reads a dot path out of a records() array row', function () {
    $rows = pathRows(
        Table::make('envelopes')
            ->columns([TextColumn::make('data.title')])
            ->records([
                ['_key' => '1', 'data' => ['title' => 'Backup finished']],
                ['_key' => '2', 'data' => []],
            ])
    );

    expect(array_column($rows, 'data.title'))->toBe(['Backup finished', null]);
});

it('matches a dot path in the in-memory search twin', function () {
    $table = Table::make('envelopes')
        ->columns([TextColumn::make('data.title')->searchable()])
        ->records([
            ['_key' => '1', 'data' => ['title' => 'Backup finished']],
            ['_key' => '2', 'data' => ['title' => 'Adapter drift']],
        ]);

    $request = Request::create('/envelopes', 'GET', ['search' => 'DRIFT']);
    app()->instance('request', $request);

    // The array source is request blind for rendering (ADR-0011 D2), so the
    // twin is exercised through the ADR-0022 resolution path, which is the
    // caller that actually consults the term.
    expect($table->matchingKeys($request))->toBe(['2']);
});

it('emits the path verbatim as the column key, and derives the v5 label from it', function () {
    // The key travels whole; the label does not. Filament v5's own chain is
    // beforeLast('.')->afterLast('.')->kebab()->replace(['-','_'],' ')->ucfirst()
    // (re-read from v5.7.3 HasLabel for this feature), so a path headers as its
    // FIRST segment in both. An author labels a path column explicitly, exactly
    // as they would in Filament; this pins that Oriel does not quietly diverge.
    expect(TextColumn::make('data.title')->toArray())
        ->toBe(['key' => 'data.title', 'label' => 'Data'])
        ->and(TextColumn::make('data.title')->label('Notification')->toArray())
        ->toBe(['key' => 'data.title', 'label' => 'Notification']);
});
