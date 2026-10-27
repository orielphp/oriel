<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/**
 * Dot-path column keys. A real model on in-memory sqlite, because the query half's point is that
 * the path compiles to `json_extract` through Laravel's own grammar; a mock would prove the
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

/**
 * The jsonPath() case: a JSON column behind a class cast, which `Model::hasCast()` compares by
 * class string and so never matches a list of cast names.
 */
class CastEnvelope extends Model
{
    protected $table = 'cast_envelopes';

    protected $guarded = [];

    public $timestamps = false;

    /** @var array<string, string> */
    protected $casts = ['payload' => AsArrayObject::class];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(PathOwner::class, 'owner_id');
    }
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

    Schema::create('cast_envelopes', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('owner_id')->nullable();
        $table->text('payload');
    });

    CastEnvelope::insert([
        ['id' => 1, 'owner_id' => 1, 'payload' => json_encode(['title' => 'Backup finished'])],
        ['id' => 2, 'owner_id' => null, 'payload' => json_encode(['title' => 'Adapter drift'])],
    ]);

    PathEnvelope::insert([
        ['id' => 1, 'owner_id' => 1, 'data' => json_encode(['title' => 'Backup finished', 'meta' => ['status' => 'success']])],
        ['id' => 2, 'owner_id' => 1, 'data' => json_encode(['title' => 'Adapter drift', 'meta' => ['status' => 'warning']])],
        ['id' => 3, 'owner_id' => null, 'data' => json_encode(['title' => 'Zephyr queued'])],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('cast_envelopes');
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

// A relation path sorts and searches. The refusal that remains (a head that is neither a relation
// nor a JSON cast) keeps its own pin below.
it('sorts a relation path, which used to be refused outright', function () {
    $request = Request::create('/envelopes', 'GET', ['sort' => 'owner.name']);

    $rows = pathRows(
        Table::make('envelopes')
            ->query(PathEnvelope::query())
            ->columns([TextColumn::make('id'), TextColumn::make('owner.name')->sortable()]),
        $request,
    );

    // Row 3 has no owner, so its subquery yields null and sqlite leads with it; the two Ada rows
    // then settle on the key tiebreaker.
    expect(array_column($rows, 'id'))->toBe([3, 1, 2]);
});

it('searches a relation path, which used to be refused outright', function () {
    $request = Request::create('/envelopes', 'GET', ['search' => 'Ada']);

    $rows = pathRows(
        Table::make('envelopes')
            ->query(PathEnvelope::query())
            ->columns([TextColumn::make('id'), TextColumn::make('owner.name')->searchable()]),
        $request,
    );

    expect(array_column($rows, 'id'))->toBe([1, 2]);
});

it('still refuses a path whose head is neither a relation nor a JSON cast', function () {
    // The positive control for the pair above: allowing relation paths must not allow a path with
    // no answer. `owner_id` is a real column with no cast and no relation, so a path over it means
    // nothing.
    $table = Table::make('envelopes')
        ->query(PathEnvelope::query())
        ->columns([TextColumn::make('owner_id.name')->sortable()]);

    expect(fn () => pathRows($table))
        ->toThrow(InvalidArgumentException::class, 'neither a relation nor a JSON cast');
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

// jsonPath(): a declared contract over sniffing. The inference reads the head's cast, and
// Laravel's cast machinery cannot answer for a class cast: isJsonCastable() matches nine literal
// names, and getCastType() returns the raw class string for anything Castable, so AsArrayObject,
// AsCollection and every application cast are invisible to it. No widening of the name list could
// fix that.

it('compiles a declared jsonPath for a cast the inference cannot recognise', function () {
    $request = Request::create('/casts', 'GET', ['sort' => 'payload.title']);

    $rows = pathRows(
        Table::make('casts')
            ->query(CastEnvelope::query())
            ->columns([TextColumn::make('payload.title')->jsonPath()->sortable()]),
        $request,
    );

    // Sorted by the EXTRACTED title rather than by id, which is only possible if
    // the arrow form reached json_extract despite the AsArrayObject cast.
    expect(array_column($rows, 'payload.title'))->toBe(['Adapter drift', 'Backup finished']);
});

it('searches a declared jsonPath the same way it sorts one', function () {
    $request = Request::create('/casts', 'GET', ['search' => 'drift']);

    $rows = pathRows(
        Table::make('casts')
            ->query(CastEnvelope::query())
            ->columns([TextColumn::make('payload.title')->jsonPath()->searchable()]),
        $request,
    );

    expect(array_column($rows, 'payload.title'))->toBe(['Adapter drift']);
});

it('refuses a path the model does not cast, and names jsonPath as the way to say so', function () {
    // The refusal stays the default; its message names the escape hatch rather than sending an
    // author with a legitimate JSON column elsewhere.
    $table = Table::make('casts')
        ->query(CastEnvelope::query())
        ->columns([TextColumn::make('payload.title')->sortable()]);

    expect(fn () => pathRows($table))
        ->toThrow(InvalidArgumentException::class, 'jsonPath()');
});

it('does not let jsonPath relax the relation-path refusal', function () {
    // A relation path needs a join strategy, which stays refused: declaring the
    // head JSON-backed is a claim about a cast, and it cannot make `owner` a
    // column. Refusing on the declaration is the point, because compiling
    // `owner->name` would reach the driver as valid SQL over a column that does
    // not exist.
    $table = Table::make('casts')
        ->query(CastEnvelope::query())
        ->columns([TextColumn::make('owner.name')->jsonPath()->sortable()]);

    expect(fn () => pathRows($table))
        ->toThrow(InvalidArgumentException::class, 'is a relation');
});

it('refuses jsonPath on a column that queries no path at all', function () {
    // Nothing to compile: the flag would be a no-op, and a silent no-op on a
    // security-adjacent query surface is worse than a loud failure. Refused when the column
    // serializes, since a sort attribute declared after jsonPath() can give it a path.
    expect(fn (): array => TextColumn::make('id')->jsonPath()->toArray())
        ->toThrow(InvalidArgumentException::class, 'has no path')
        ->and(fn (): array => TextColumn::make('id')->jsonPath()->sortable(['title'])->toArray())
        ->toThrow(InvalidArgumentException::class, 'has no path')
        ->and(TextColumn::make('id')->jsonPath()->sortable(['meta.title'])->toArray()['sortable'])->toBeTrue();
});

it('keeps jsonPath off the wire, since only the query cares', function () {
    expect(TextColumn::make('payload.title')->jsonPath()->sortable()->toArray())
        ->toBe(['key' => 'payload.title', 'label' => 'Payload', 'sortable' => true]);
});

it('does not let jsonPath relax the summarizer refusal either', function () {
    $table = Table::make('casts')
        ->query(CastEnvelope::query())
        ->columns([
            TextColumn::make('id'),
            TextColumn::make('payload.title')->jsonPath()->summarize(Sum::make()),
        ]);

    // Aggregating a JSON-extracted value answers differently per driver
    // (SQLite's json_extract returns the raw value where MySQL's is wrapped in
    // json_unquote), so it stays refused rather than guessed at.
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

    // The array source is request-blind for rendering, so the term is exercised through the
    // selection resolution path, the caller that consults it.
    expect($table->matchingKeys($request))->toBe(['2']);
});

// jsonPath() is read only on the query branch (ResolvesRecordPaths), so a records() source never
// reaches it: no model, no SQL, nothing to compile against. Refused at serialization rather than
// left a silent no-op, and checked there rather than in jsonPath() because records() may be called
// before or after jsonPath().
it('refuses jsonPath on a records() array source, at serialization', function () {
    $table = Table::make('envelopes')
        ->columns([TextColumn::make('data.title')->jsonPath()])
        ->records([['_key' => '1', 'data' => ['title' => 'Backup finished']]]);

    expect(fn () => $table->toNode())
        ->toThrow(InvalidArgumentException::class, 'data.title');
});

// The positive control: the same jsonPath() column serializes on a query()-backed table (the
// CastEnvelope fixture and pathRows() above), so the refusal targets records() rather than a
// broken feature.
it('still serializes a jsonPath column fine on a query()-source table', function () {
    $rows = pathRows(
        Table::make('casts')
            ->query(CastEnvelope::query())
            ->columns([TextColumn::make('payload.title')->jsonPath()])
    );

    expect(array_column($rows, 'payload.title'))->toBe(['Backup finished', 'Adapter drift']);
});

it('emits the path verbatim as the column key, and derives the v5 label from it', function () {
    // The key travels whole; the label does not. v5's chain is
    // beforeLast('.')->afterLast('.')->kebab()->replace(['-','_'],' ')->ucfirst(), so a path
    // headers as its first segment in both. An author labels a path column explicitly, as in
    // Filament; this pins that Oriel does not diverge.
    expect(TextColumn::make('data.title')->toArray())
        ->toBe(['key' => 'data.title', 'label' => 'Data'])
        ->and(TextColumn::make('data.title')->label('Notification')->toArray())
        ->toBe(['key' => 'data.title', 'label' => 'Notification']);
});
