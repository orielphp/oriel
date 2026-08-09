<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * Relation-path sorting and searching (ADR-0055 D1). Real models on in-memory
 * sqlite for the same reason ColumnPathTest uses them: the deliverable is the
 * SQL the grammar compiles, and a mock would prove the intent rather than the
 * query.
 */
class RpCompany extends Model
{
    protected $table = 'rp_companies';

    protected $guarded = [];

    public $timestamps = false;
}

class RpAuthor extends Model
{
    protected $table = 'rp_authors';

    protected $guarded = [];

    public $timestamps = false;

    /** @var array<string, string> */
    protected $casts = ['meta' => 'array'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(RpCompany::class, 'company_id');
    }

    public function badge(): HasOne
    {
        return $this->hasOne(RpBadge::class, 'author_id');
    }
}

class RpBadge extends Model
{
    protected $table = 'rp_badges';

    protected $guarded = [];

    public $timestamps = false;
}

class RpPost extends Model
{
    protected $table = 'rp_posts';

    protected $guarded = [];

    public $timestamps = false;

    public function author(): BelongsTo
    {
        return $this->belongsTo(RpAuthor::class, 'author_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(RpComment::class, 'post_id');
    }

    public function pin(): MorphOne
    {
        return $this->morphOne(RpPin::class, 'pinnable');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo('subject');
    }
}

class RpComment extends Model
{
    protected $table = 'rp_comments';

    protected $guarded = [];

    public $timestamps = false;
}

class RpPin extends Model
{
    protected $table = 'rp_pins';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('rp_companies', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('rp_authors', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('company_id')->nullable();
        $table->string('name');
        $table->text('meta')->nullable();
    });

    Schema::create('rp_badges', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('author_id');
        $table->string('rank');
    });

    Schema::create('rp_posts', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('author_id')->nullable();
        $table->nullableMorphs('subject');
        $table->string('title');
    });

    Schema::create('rp_comments', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id');
        $table->string('body');
    });

    Schema::create('rp_pins', function (Blueprint $table): void {
        $table->id();
        $table->nullableMorphs('pinnable');
        $table->string('note');
    });

    RpCompany::insert([
        ['id' => 1, 'name' => 'Zenith'],
        ['id' => 2, 'name' => 'Acme'],
    ]);

    // Company assignment is DELIBERATELY crossed against author name: Mo works
    // at Acme and Ada at Zenith. Ordering by author.name and ordering by
    // author.company.name therefore produce OPPOSITE row orders, so a compiler
    // that walked one segment where two were asked for cannot pass.
    RpAuthor::insert([
        ['id' => 1, 'company_id' => 2, 'name' => 'Mo', 'meta' => json_encode(['nickname' => 'Whiskers'])],
        ['id' => 2, 'company_id' => 1, 'name' => 'Ada', 'meta' => json_encode(['nickname' => 'Apricot'])],
    ]);

    RpBadge::insert([
        ['id' => 1, 'author_id' => 1, 'rank' => 'silver'],
        ['id' => 2, 'author_id' => 2, 'rank' => 'gold'],
    ]);

    // Non-degenerate staging: the two authors rank OPPOSITE ways by name (Ada,
    // Mo) and by company (Zenith, Acme), so one hop and two hops cannot produce
    // the same row order. A compiler that walked the wrong number of segments
    // would pass on data where they agreed.
    RpPost::insert([
        ['id' => 1, 'author_id' => 1, 'subject_type' => null, 'subject_id' => null, 'title' => 'Alpha'],
        ['id' => 2, 'author_id' => 2, 'subject_type' => null, 'subject_id' => null, 'title' => 'Beta'],
    ]);

    RpComment::insert([
        ['id' => 1, 'post_id' => 1, 'body' => 'needs work'],
        ['id' => 2, 'post_id' => 2, 'body' => 'shipped it'],
    ]);

    RpPin::insert([
        ['id' => 1, 'pinnable_type' => RpPost::class, 'pinnable_id' => 2, 'note' => 'aardvark'],
        ['id' => 2, 'pinnable_type' => RpPost::class, 'pinnable_id' => 1, 'note' => 'zebra'],
    ]);
});

afterEach(function (): void {
    foreach (['rp_pins', 'rp_comments', 'rp_posts', 'rp_badges', 'rp_authors', 'rp_companies'] as $table) {
        Schema::dropIfExists($table);
    }
});

/**
 * @param  array<string, mixed>  $query
 * @return list<array<string, mixed>>
 */
function rpRows(Table $table, array $query = []): array
{
    app()->instance('request', Request::create('/posts', 'GET', $query));

    return $table->toNode()['props']['rows'];
}

function rpPosts(): Table
{
    return Table::make('posts')->query(RpPost::query());
}

/**
 * Every statement the callback runs, as {sql, bindings}. Read off the connection
 * rather than reconstructed, so the assertion is about what the driver was
 * actually handed.
 *
 * @return list<array{sql: string, bindings: array<int, mixed>}>
 */
function rpCapture(Closure $callback): array
{
    $statements = [];

    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
    });

    $callback();

    return $statements;
}

/**
 * The row-fetching select, which is the only statement carrying the table's
 * order; the paginator's own count query strips orders unconditionally.
 *
 * @param  list<array{sql: string, bindings: array<int, mixed>}>  $statements
 */
function rpRowSelect(array $statements): string
{
    foreach ($statements as $statement) {
        if (str_contains($statement['sql'], 'order by')) {
            return $statement['sql'];
        }
    }

    return '';
}

it('sorts through one relation hop', function (): void {
    $rows = rpRows(
        rpPosts()->columns([TextColumn::make('id'), TextColumn::make('author.name')->sortable()]),
        ['sort' => 'author.name'],
    );

    // Ada (post 2) before Mo (post 1), which is the reverse of the key order, so
    // the subquery decided it rather than the tiebreaker.
    expect(array_column($rows, 'id'))->toBe([2, 1]);
});

it('sorts through two relation hops, which the leading segment alone could not reach', function (): void {
    $rows = rpRows(
        rpPosts()->columns([TextColumn::make('id'), TextColumn::make('author.company.name')->sortable()]),
        ['sort' => 'author.company.name'],
    );

    // Acme (post 1) before Zenith (post 2), the REVERSE of what one hop gives on
    // this data, which is the whole point of the crossed staging above.
    expect(array_column($rows, 'id'))->toBe([1, 2]);

    expect(array_column(rpRows(
        rpPosts()->columns([TextColumn::make('id'), TextColumn::make('author.company.name')->sortable()]),
        ['sort' => '-author.company.name'],
    ), 'id'))->toBe([2, 1]);
});

it('orders by a correlated subquery rather than joining the outer query', function (): void {
    // The shape matters beyond the row order: a join on the OUTER query would
    // multiply rows wherever a to-many is involved and would move the
    // pagination total, which is exactly the failure mode a scalar subquery
    // exists to avoid.
    $statements = rpCapture(fn (): array => rpRows(
        rpPosts()->columns([TextColumn::make('id'), TextColumn::make('author.company.name')->sortable()]),
        ['sort' => 'author.company.name'],
    ));

    $select = rpRowSelect($statements);

    expect($select)
        ->toContain('order by (select')
        // The second hop is joined INSIDE the subquery, which is what makes
        // depth work without touching the outer row set.
        ->toContain('inner join "rp_authors"');

    expect(substr($select, 0, (int) strpos($select, 'order by')))
        ->not->toContain('join');
});

it('sorts through a hasOne hop', function (): void {
    $rows = rpRows(
        Table::make('authors')->query(RpAuthor::query())
            ->columns([TextColumn::make('id'), TextColumn::make('badge.rank')->sortable()]),
        ['sort' => 'badge.rank'],
    );

    // gold (author 2) before silver (author 1).
    expect(array_column($rows, 'id'))->toBe([2, 1]);
});

it('sorts through a morphOne hop, carrying the morph class as a BINDING', function (): void {
    $rows = rpRows(
        rpPosts()->columns([TextColumn::make('id'), TextColumn::make('pin.note')->sortable()]),
        ['sort' => 'pin.note'],
    );

    // aardvark is pinned to post 2, zebra to post 1.
    expect(array_column($rows, 'id'))->toBe([2, 1]);

    // The class string travels as a BINDING rather than being escaped into the
    // SQL. That is what `orderBy()` taking a builder buys: it routes through
    // createSub(), which lifts the subquery's bindings into the query's own
    // `order` bucket. An Expression composed into a CASE string would have had
    // nowhere to put them.
    $statements = rpCapture(fn (): array => rpRows(
        rpPosts()->columns([TextColumn::make('id'), TextColumn::make('pin.note')->sortable()]),
        ['sort' => 'pin.note'],
    ));

    $row = array_values(array_filter($statements, fn (array $s): bool => str_contains($s['sql'], 'order by (select')))[0];

    expect($row['bindings'])->toContain(RpPost::class)
        ->and($row['sql'])->not->toContain(RpPost::class);
});

it('refuses to sort through a to-many hop, and says why', function (): void {
    $table = rpPosts()->columns([TextColumn::make('id'), TextColumn::make('comments.body')->sortable()]);

    expect(fn (): array => rpRows($table))
        ->toThrow(InvalidArgumentException::class, 'An order needs ONE value per row');
});

it('SEARCHES through a to-many hop, which is the asymmetry the record argues for', function (): void {
    $rows = rpRows(
        rpPosts()->columns([TextColumn::make('id'), TextColumn::make('comments.body')->searchable()]),
        ['search' => 'shipped'],
    );

    // An EXISTS asks whether ANY related row matches, which is what a reader
    // searching a table means. The same hop has no answer for an order.
    expect(array_column($rows, 'id'))->toBe([2]);
});

it('refuses to sort through a polymorphic MorphTo, whose table differs per row', function (): void {
    $table = rpPosts()->columns([TextColumn::make('id'), TextColumn::make('subject.title')->sortable()]);

    expect(fn (): array => rpRows($table))
        ->toThrow(InvalidArgumentException::class, 'whose related table differs per row');
});

it('searches through two relation hops', function (): void {
    $rows = rpRows(
        rpPosts()->columns([TextColumn::make('id'), TextColumn::make('author.company.name')->searchable()]),
        ['search' => 'Acme'],
    );

    expect(array_column($rows, 'id'))->toBe([1]);
});

it('composes a relation path with a JSON path in its tail', function (): void {
    // The walk stops at the first segment that is not a relation, so everything
    // after it is an attribute path on the model the walk reached. This is one
    // relation hop and then a JSON extraction on the authors table.
    $rows = rpRows(
        rpPosts()->columns([TextColumn::make('id'), TextColumn::make('author.meta.nickname')->sortable()]),
        ['sort' => 'author.meta.nickname'],
    );

    // Apricot (post 2) before Whiskers (post 1).
    expect(array_column($rows, 'id'))->toBe([2, 1]);
});

it('resolves an EXPLICIT search target through its whole chain, closing the ADR-0051 divergence', function (): void {
    // ADR-0051 resolved only the LEADING segment, so this searched for a column
    // literally named "company.name" on the authors table.
    $rows = rpRows(
        rpPosts()->columns([TextColumn::make('id'), TextColumn::make('title')->searchable(['author.company.name'])]),
        ['search' => 'Zenith'],
    );

    expect(array_column($rows, 'id'))->toBe([2]);
});

it('resolves a table-level extra target through its whole chain too', function (): void {
    $rows = rpRows(
        rpPosts()->searchable(['author.company.name'])->columns([TextColumn::make('id'), TextColumn::make('title')]),
        ['search' => 'Acme'],
    );

    expect(array_column($rows, 'id'))->toBe([1]);
});

it('refuses a relation path under a null order or a fallback chain', function (): void {
    // The bounded limit, stated by the message rather than discovered by a
    // reader: OrderExpression composes a portable CASE through an identifier
    // guard, and a correlated subquery cannot travel inside one without losing
    // its bindings.
    expect(fn (): array => rpRows(
        rpPosts()
            ->defaultSort(SortExpression::column('author.name')->nullsLast())
            ->columns([TextColumn::make('id'), TextColumn::make('author.name')->sortable()]),
    ))->toThrow(InvalidArgumentException::class, 'can only be a plain column reference');

    expect(fn (): array => rpRows(
        rpPosts()
            ->defaultSort(SortExpression::coalesce('title', 'author.name'))
            ->columns([TextColumn::make('id'), TextColumn::make('title')->sortable()]),
    ))->toThrow(InvalidArgumentException::class, 'cannot stand where a name is required');
});

it('refuses a sortable to-many path on the RENDER path, before any reader clicks', function (): void {
    // Eagerly, exactly as the JSON refusal already was: v5 defers the identical
    // check to applySort(), so its authors meet it on the first click instead.
    $table = rpPosts()->columns([TextColumn::make('id'), TextColumn::make('comments.body')->sortable()]);

    expect(fn (): array => rpRows($table))->toThrow(InvalidArgumentException::class);
});

it('keeps a searchable to-many path buildable, which the shared eager check must not refuse', function (): void {
    // The positive control for the pin above: the eager check reads sortable and
    // searchable SEPARATELY since ADR-0055, and a single combined condition
    // would have refused this table at construction.
    expect(fn (): array => rpRows(
        rpPosts()->columns([TextColumn::make('id'), TextColumn::make('comments.body')->searchable()]),
    ))->not->toThrow(InvalidArgumentException::class);
});
