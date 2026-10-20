<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The table search. Verified against Filament v5.7.5's `Columns/Concerns/CanBeSearchable`,
 * `Concerns/CanSearchRecords`, and `Table/Concerns/CanSearchRecords`.
 */
class SwOwner extends Model
{
    protected $table = 'sw_owners';

    protected $guarded = [];

    public $timestamps = false;
}

class SwWidget extends Model
{
    protected $table = 'sw_widgets';

    protected $guarded = [];

    public $timestamps = false;

    /** @var array<string, string> */
    protected $casts = ['meta' => 'array'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(SwOwner::class, 'owner_id');
    }
}

beforeEach(function () {
    Schema::create('sw_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('sw_widgets', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('owner_id')->nullable();
        $table->string('name');
        $table->string('email');
        $table->string('first_name')->nullable();
        $table->string('last_name')->nullable();
        $table->string('secret_code')->nullable();
        $table->text('meta')->nullable();
    });

    SwOwner::insert([
        ['id' => 1, 'name' => 'Grace Owner'],
        ['id' => 2, 'name' => 'Ada Owner'],
    ]);

    SwWidget::insert([
        ['id' => 1, 'owner_id' => 1, 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'secret_code' => 'X1', 'meta' => json_encode(['title' => 'Engine'])],
        ['id' => 2, 'owner_id' => 2, 'name' => 'Grace Hopper', 'email' => 'grace@example.com', 'first_name' => 'Grace', 'last_name' => 'Hopper', 'secret_code' => 'X2', 'meta' => json_encode(['title' => 'Compiler'])],
        ['id' => 3, 'owner_id' => 1, 'name' => 'Adamant Ltd', 'email' => 'contact@adamant.test', 'first_name' => 'Adam', 'last_name' => 'Ant', 'secret_code' => 'X3', 'meta' => json_encode(['title' => 'Adapter'])],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('sw_widgets');
    Schema::dropIfExists('sw_owners');
});

function swTable(): Table
{
    return Table::make('widgets')->query(SwWidget::query()->orderBy('id'));
}

/**
 * @param  array<string, mixed>  $parameters
 * @return list<string>
 */
function swNames(Table $table, array $parameters = []): array
{
    $request = Request::create('/widgets', 'GET', $parameters);
    app()->instance('request', $request);

    // Canonical minimisation omits `rows` entirely when a search or filter
    // leaves nothing to show, rather than serializing an empty array.
    return array_column($table->toNode()['props']['rows'] ?? [], 'name');
}

// --- The v5 signature and its defaults ---------------------------------

it('defaults searchable() to global only, matching v5', function () {
    $column = TextColumn::make('name')->searchable();

    expect($column->isGloballySearchable())->toBeTrue()
        ->and($column->isIndividuallySearchable())->toBeFalse()
        ->and($column->toArray())->toBe(['key' => 'name', 'label' => 'Name', 'searchable' => true]);
});

it('adds individuallySearchable to the wire when isIndividual is true', function () {
    $column = TextColumn::make('name')->searchable(isIndividual: true);

    expect($column->toArray())->toBe(['key' => 'name', 'label' => 'Name', 'searchable' => true, 'individuallySearchable' => true]);
});

it('omits searchable from the wire for an individual-only column, isGlobal: false', function () {
    $column = TextColumn::make('name')->searchable(isGlobal: false, isIndividual: true);

    expect($column->isGloballySearchable())->toBeFalse()
        ->and($column->isIndividuallySearchable())->toBeTrue()
        ->and($column->toArray())->toBe(['key' => 'name', 'label' => 'Name', 'individuallySearchable' => true]);
});

it('refuses query() or isIndividual on a column declared not searchable', function () {
    expect(fn () => TextColumn::make('name')->searchable(false, isIndividual: true))
        ->toThrow(InvalidArgumentException::class, 'could never run');

    expect(fn () => TextColumn::make('name')->searchable(false, query: fn (Builder $query): Builder => $query))
        ->toThrow(InvalidArgumentException::class, 'could never run');
});

// --- Individual (per-column) search -------------------------------------

it('narrows the query to one column\'s own individual search', function () {
    // Staged across two crossing rows. Narrowing is only observable when the term lives in one
    // row's name and a different row's email: on the base fixture every "Ada" row matches through
    // either column ("ada@example.com", "contact@adamant.test"), so a per-column pass that leaked
    // into its siblings would return the identical set.
    SwWidget::insert([
        ['id' => 4, 'owner_id' => 1, 'name' => 'Nova Adams', 'email' => 'n.adams@example.com', 'first_name' => 'Nova', 'last_name' => 'Adams', 'secret_code' => 'X4', 'meta' => null],
        ['id' => 5, 'owner_id' => 2, 'name' => 'Priya Kapoor', 'email' => 'nova@example.com', 'first_name' => 'Priya', 'last_name' => 'Kapoor', 'secret_code' => 'X5', 'meta' => null],
    ]);

    $table = swTable()->columns([
        TextColumn::make('name')->searchable(isGlobal: false, isIndividual: true),
        TextColumn::make('email')->searchable(isGlobal: false, isIndividual: true),
    ]);

    // "Nova" is row 4's name and row 5's email and appears nowhere else, so
    // each channel returns exactly one row, and a leak into the sibling column
    // returns both. This pair is what catches the widening mutant.
    expect(swNames($table, ['column_search' => ['name' => 'Nova']]))->toBe(['Nova Adams']);
    expect(swNames($table, ['column_search' => ['email' => 'Nova']]))->toBe(['Priya Kapoor']);

    // And the multi-row case, which the crossing pair does not otherwise cover.
    expect(swNames($table, ['column_search' => ['name' => 'Ada']]))
        ->toBe(['Ada Lovelace', 'Adamant Ltd', 'Nova Adams']);
});

it('ANDs two individual column searches together', function () {
    $table = swTable()->columns([
        TextColumn::make('name')->searchable(isGlobal: false, isIndividual: true),
        TextColumn::make('email')->searchable(isGlobal: false, isIndividual: true),
    ]);

    expect(swNames($table, ['column_search' => ['name' => 'Ada', 'email' => 'ada@example.com']]))
        ->toBe(['Ada Lovelace']);

    // The SQL is the assertion the composition doctrine actually cares about:
    // two separate top-level AND-ed groups, not one OR chain.
    $request = Request::create('/widgets', 'GET', ['column_search' => ['name' => 'Ada', 'email' => 'ada@example.com']]);
    $sql = $table->filteredQuery($request)->toRawSql();

    // The ESCAPE clause rides every comparison; the composition this test is about, two AND-ed
    // groups rather than one OR chain, is independent of it.
    expect($sql)->toContain('where ("name" like \'%Ada%\' escape \'!\') and ("email" like \'%ada@example.com%\' escape \'!\')');
});

it('ANDs an individual column search with the global term', function () {
    $table = swTable()->columns([
        TextColumn::make('name')->searchable(isIndividual: true),
        TextColumn::make('email')->searchable(),
    ]);

    // The global term matches both example.com widgets; the individual search
    // on name then narrows to the one whose name also matches.
    expect(swNames($table, ['search' => 'example.com', 'column_search' => ['name' => 'Grace']]))
        ->toBe(['Grace Hopper']);
});

it('excludes an isGlobal: false column from the global term but keeps it individually searchable', function () {
    $table = swTable()->columns([
        TextColumn::make('name')->searchable(isGlobal: false, isIndividual: true),
        TextColumn::make('email')->searchable(),
    ]);

    // "Lovelace" appears only in name, which is not globally searchable here.
    expect(swNames($table, ['search' => 'Lovelace']))->toBe([]);

    // The identical term still narrows through the individual channel.
    expect(swNames($table, ['column_search' => ['name' => 'Lovelace']]))->toBe(['Ada Lovelace']);
});

it('keeps the global search prop absent for an individual-only column', function () {
    $table = swTable()->columns([
        TextColumn::make('name')->searchable(isGlobal: false, isIndividual: true),
    ]);

    $request = Request::create('/widgets', 'GET', ['column_search' => ['name' => 'Ada']]);
    app()->instance('request', $request);

    $props = $table->toNode()['props'];

    expect($props)->not->toHaveKey('search')
        ->and($props['columnSearches'])->toBe(['name' => 'Ada']);
});

it('shows the global search prop once any column is globally searchable', function () {
    // The positive control for the absence above: the same shape of table,
    // but the column is left at its default (global), produces the prop.
    $table = swTable()->columns([
        TextColumn::make('name')->searchable(),
    ]);

    expect($table->toNode()['props']['search'])->toBe(['enabled' => true]);
});

it('whitelists column_search: drops an undeclared key and a column that is not individually searchable', function () {
    $table = swTable()->columns([
        TextColumn::make('name')->searchable(),
        TextColumn::make('email')->searchable(),
    ]);

    // "name" is searchable() but not INDIVIDUALLY so; "bogus" names no column
    // at all. Neither may narrow the result.
    expect(swNames($table, ['column_search' => ['name' => 'Grace', 'bogus' => 'Grace']]))
        ->toBe(['Ada Lovelace', 'Grace Hopper', 'Adamant Ltd']);
});

// --- Term splitting -------------------------------------------------------

it('splits a multi-word term into its own AND group per word, ORing across targets', function () {
    $columns = [
        TextColumn::make('name')->searchable(),
        TextColumn::make('email')->searchable(),
    ];

    // Split (the default): each word must match SOMEWHERE, independently.
    // "lovelace" only ever matches widget 1's name; "example" matches widgets
    // 1 and 2's email. The AND of the two groups leaves only widget 1.
    $split = swTable()->columns($columns);
    expect(swNames($split, ['search' => 'lovelace example']))->toBe(['Ada Lovelace']);

    // splitSearchTerms(false): the SAME string is now one literal phrase, and
    // no row's name or email contains "lovelace example" contiguously.
    $literal = swTable()->columns($columns)->splitSearchTerms(false);
    expect(swNames($literal, ['search' => 'lovelace example']))->toBe([]);
});

// --- Column-level array targets -------------------------------------------

it('ORs a column across its own declared array of search targets', function () {
    $table = swTable()->columns([
        TextColumn::make('name')->searchable(['first_name', 'last_name']),
    ]);

    // "name" itself is never consulted once targets are declared: only
    // first_name/last_name are.
    expect(swNames($table, ['search' => 'Adam']))->toBe(['Adamant Ltd']);
    expect(swNames($table, ['search' => 'Hopper']))->toBe(['Grace Hopper']);
});

// --- Table-level extra targets --------------------------------------------

it('resolves a relationship-path extra target through whereRelation', function () {
    $table = swTable()
        ->columns([TextColumn::make('name')])
        ->searchable(['owner.name']);

    // "Grace" narrows to owner 1's widgets, "Owner" (shared by both owner
    // names) does not narrow further; split terms AND, so the intersection is
    // owner 1's two widgets.
    expect(swNames($table, ['search' => 'Grace Owner']))->toBe(['Ada Lovelace', 'Adamant Ltd']);

    // The SQL itself is the composition doctrine's real assertion: a relation
    // path compiles to an EXISTS subquery over the related table rather than a
    // two-part column name.
    $sql = $table->splitSearchTerms(false)
        ->filteredQuery(Request::create('/widgets', 'GET', ['search' => 'Grace Owner']))
        ->toRawSql();

    expect($sql)->toContain('exists (select * from "sw_owners" where "sw_widgets"."owner_id" = "sw_owners"."id"')
        ->and($sql)->toContain('like \'%Grace Owner%\'');
});

it('evaluates a closure extra target as its own clause, accepting a mutate-only return', function () {
    $table = swTable()
        ->columns([TextColumn::make('name')->searchable(false)])
        ->searchable([function (Builder $query, string $search): void {
            $query->where('secret_code', $search);
        }]);

    expect(swNames($table, ['search' => 'X3']))->toBe(['Adamant Ltd']);
});

it('names the offending closure when a search target closure returns the wrong type', function () {
    $table = swTable()
        ->columns([TextColumn::make('name')->searchable(false)])
        ->searchable([fn (Builder $query, string $search): string => 'oops']);

    expect(fn () => swNames($table, ['search' => 'x']))
        ->toThrow(InvalidArgumentException::class, "table's searchable() extra target");
});

it('replaces the whole global pass with searchUsing(), leaving individual search untouched', function () {
    $table = swTable()
        ->columns([
            TextColumn::make('name')->searchable(isGlobal: false, isIndividual: true),
        ])
        ->searchUsing(fn (Builder $query, string $search): Builder => $query->where('secret_code', '=', $search));

    // searchUsing() is an exact match, not a LIKE: the global pass is fully
    // replaced rather than merely supplemented.
    expect(swNames($table, ['search' => 'X2']))->toBe(['Grace Hopper']);
    expect(swNames($table, ['search' => 'X']))->toBe([]);

    // The individual channel is a separate pass and still narrows normally.
    expect(swNames($table, ['column_search' => ['name' => 'Ada']]))
        ->toBe(['Ada Lovelace', 'Adamant Ltd']);
});

it('overrides the global gate explicitly with Table::searchable(true|false)', function () {
    // false suppresses the gate even though a column is globally searchable.
    $forcedOff = swTable()->columns([TextColumn::make('name')->searchable()])->searchable(false);
    expect($forcedOff->toNode()['props'])->not->toHaveKey('search');

    // true forces the gate on even with no searchable column at all.
    $forcedOn = swTable()->columns([TextColumn::make('name')])->searchable(true);
    expect($forcedOn->toNode()['props']['search'])->toBe(['enabled' => true]);
});

it('refuses an empty string in Table::searchable()\'s extra target array', function () {
    expect(fn () => swTable()->columns([TextColumn::make('name')])->searchable(['']))
        ->toThrow(InvalidArgumentException::class, 'empty string');
});

// --- Loud in-memory refusals (the supportsInMemory guard) ---------------

it('refuses a closure extra target in memory', function () {
    $table = Table::make('widgets')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->searchable([fn (Builder $query, string $search): Builder => $query]);

    expect(fn () => $table->matchingKeys(Request::create('/widgets', 'GET', ['search' => 'Ada'])))
        ->toThrow(InvalidArgumentException::class, 'requires a query() data source');
});

it('refuses a column query() closure in memory', function () {
    $table = Table::make('widgets')
        ->columns([TextColumn::make('name')->searchable(query: fn (Builder $query, string $search): Builder => $query)])
        ->records([['_key' => '1', 'name' => 'Ada']]);

    expect(fn () => $table->matchingKeys(Request::create('/widgets', 'GET', ['search' => 'Ada'])))
        ->toThrow(InvalidArgumentException::class, 'query() closure');
});

it('refuses an explicitly declared relationship-path target in memory, column and table alike', function () {
    $columnTargetTable = Table::make('widgets')
        ->columns([TextColumn::make('name')->searchable(['owner.name'])])
        ->records([['_key' => '1', 'name' => 'Ada', 'owner' => ['name' => 'Grace Owner']]]);

    expect(fn () => $columnTargetTable->matchingKeys(Request::create('/widgets', 'GET', ['search' => 'Grace'])))
        ->toThrow(InvalidArgumentException::class, 'dot path');

    $extraTargetTable = Table::make('widgets')
        ->columns([TextColumn::make('name')])
        ->searchable(['owner.name'])
        ->records([['_key' => '1', 'name' => 'Ada', 'owner' => ['name' => 'Grace Owner']]]);

    expect(fn () => $extraTargetTable->matchingKeys(Request::create('/widgets', 'GET', ['search' => 'Grace'])))
        ->toThrow(InvalidArgumentException::class, 'dot path');
});

it('still resolves a column\'s own dotted key in memory, the exempt default target', function () {
    // The precedent this refusal must not regress: a column's own key, dotted or not, resolves
    // through resolveArrayState() (ColumnPathTest).
    $table = Table::make('widgets')
        ->columns([TextColumn::make('meta.title')->searchable()])
        ->records([
            ['_key' => '1', 'meta' => ['title' => 'Engine']],
            ['_key' => '2', 'meta' => ['title' => 'Compiler']],
        ]);

    expect($table->matchingKeys(Request::create('/widgets', 'GET', ['search' => 'Engine'])))->toBe(['1']);
});

it('refuses searchUsing() in memory', function () {
    $table = Table::make('widgets')
        ->columns([TextColumn::make('name')->searchable()])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->searchUsing(fn (Builder $query, string $search): Builder => $query);

    expect(fn () => $table->matchingKeys(Request::create('/widgets', 'GET', ['search' => 'Ada'])))
        ->toThrow(InvalidArgumentException::class, 'searchUsing()');
});

it('lets a plain string extra target and an individual column search resolve in memory', function () {
    $table = Table::make('widgets')
        ->columns([TextColumn::make('name')->searchable(isGlobal: false, isIndividual: true)])
        ->searchable(['email'])
        ->records([
            ['_key' => '1', 'name' => 'Ada', 'email' => 'ada@example.com'],
            ['_key' => '2', 'name' => 'Grace', 'email' => 'grace@example.com'],
        ]);

    expect($table->matchingKeys(Request::create('/widgets', 'GET', ['search' => 'grace@example.com'])))
        ->toBe(['2']);

    expect($table->matchingKeys(Request::create('/widgets', 'GET', ['column_search' => ['name' => 'Ada']])))
        ->toBe(['1']);
});

// --- A LIKE metacharacter in the reader's own term -----------------------

/**
 * Every assertion here is at the results surface rather than the SQL string, because the three
 * possible states are indistinguishable in a term's own text and differ only in what comes back:
 * unescaped, a `%` matches every row; escaped with no `ESCAPE` clause it matches none on SQLite;
 * escaped with the clause it matches the literal. A SQL assertion passes on two of those three.
 *
 * The decoy row is what makes the mixed-term case non-degenerate. `50% off` against an unescaped
 * LIKE compiles to `%50% off%`, whose inner `%` spans any text at all, so it matches "Ada 50
 * percent off" too; only the escaped form separates them.
 */
describe('LIKE metacharacters in a search term', function () {
    beforeEach(function () {
        SwWidget::insert([
            ['id' => 4, 'owner_id' => 1, 'name' => 'Ada 50% off', 'email' => 'p@example.com', 'first_name' => 'Ada', 'last_name' => 'Pct', 'secret_code' => 'X4', 'meta' => null],
            ['id' => 5, 'owner_id' => 1, 'name' => 'Ada_2000', 'email' => 'u@example.com', 'first_name' => 'Ada', 'last_name' => 'Score', 'secret_code' => 'X5', 'meta' => null],
            ['id' => 6, 'owner_id' => 1, 'name' => 'Ada 50 percent off', 'email' => 'd@example.com', 'first_name' => 'Ada', 'last_name' => 'Decoy', 'secret_code' => 'X6', 'meta' => null],
            ['id' => 7, 'owner_id' => 1, 'name' => 'Ada! bang', 'email' => 'b@example.com', 'first_name' => 'Ada', 'last_name' => 'Bang', 'secret_code' => 'X7', 'meta' => null],
            ['id' => 8, 'owner_id' => 1, 'name' => 'Ada \\ slash', 'email' => 's@example.com', 'first_name' => 'Ada', 'last_name' => 'Slash', 'secret_code' => 'X8', 'meta' => null],
        ]);
    });

    $searchableTable = fn (): Table => swTable()->columns([TextColumn::make('name')->searchable()]);

    it('matches a percent sign literally rather than as a wildcard', function () use ($searchableTable) {
        expect(swNames($searchableTable(), ['search' => '%']))->toBe(['Ada 50% off']);
    });

    it('matches an underscore literally rather than as a single-character wildcard', function () use ($searchableTable) {
        expect(swNames($searchableTable(), ['search' => '_']))->toBe(['Ada_2000']);
    });

    it('keeps a metacharacter inside a longer term from spanning arbitrary text', function () use ($searchableTable) {
        // The decoy differs from the match only in the text the unescaped `%`
        // would have spanned.
        expect(swNames($searchableTable(), ['search' => '50% off']))->toBe(['Ada 50% off']);
    });

    it('matches its own escape character literally, whichever character that is', function () use ($searchableTable) {
        // Holds under any correct escape character: an implementation that
        // escapes `%` and `_` but not the escape character itself emits a
        // dangling escape, which is an error or a dropped character depending on
        // the engine, and never this row alone.
        expect(swNames($searchableTable(), ['search' => '!']))->toBe(['Ada! bang']);
        expect(swNames($searchableTable(), ['search' => '\\']))->toBe(['Ada \\ slash']);
    });

    it('still matches ordinary text, so the escaping did not disable the search', function () use ($searchableTable) {
        // The positive control. Every assertion above is a narrowing, and a
        // search that matched nothing at all would satisfy all of them.
        expect(swNames($searchableTable(), ['search' => 'Ada']))
            ->toBe(['Ada Lovelace', 'Adamant Ltd', 'Ada 50% off', 'Ada_2000', 'Ada 50 percent off', 'Ada! bang', 'Ada \\ slash']);
    });

    it('gives a records() source the same answers as the query source', function () {
        // The in-memory twin matches literally too. Pinning the two sources together is what stops
        // either half drifting on a metacharacter term.
        $records = [
            ['_key' => '1', 'name' => 'Ada 50% off'],
            ['_key' => '2', 'name' => 'Ada 50 percent off'],
            ['_key' => '3', 'name' => 'Ada_2000'],
        ];

        $table = Table::make('widgets')
            ->columns([TextColumn::make('name')->searchable()])
            ->records($records);

        expect($table->matchingKeys(Request::create('/widgets', 'GET', ['search' => '50% off'])))->toBe(['1'])
            ->and($table->matchingKeys(Request::create('/widgets', 'GET', ['search' => '_'])))->toBe(['3']);
    });
});

it('folds the case of a table search on PostgreSQL, whose LIKE is case sensitive, and leaves SQLite alone', function (string $driver, string $expected, string $binding) {
    config()->set("database.connections.sw_{$driver}", ['driver' => $driver, 'database' => 'compilation', 'prefix' => '']);

    $table = Table::make('widgets')
        ->query(SwWidget::on("sw_{$driver}"))
        ->columns([TextColumn::make('name')->searchable(), TextColumn::make('owner.name')->searchable()]);

    $search = new ReflectionMethod($table, 'applySearch');
    $query = $search->invoke($table, SwWidget::on("sw_{$driver}"), 'AdA', []);

    expect($query->toSql())->toContain($expected)
        ->and($query->getBindings())->toBe([$binding, $binding]);
})->with([
    'pgsql' => ['pgsql', 'lower("name"::text) like ?', '%ada%'],
    'sqlite' => ['sqlite', '("name" like ?', '%AdA%'],
]);
