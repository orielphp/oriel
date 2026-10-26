<?php

declare(strict_types=1);

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * Ordering composition. A real model on in-memory sqlite, because the claim under test is about
 * SQL: which ORDER BY clauses reach the driver, in which order, when a base query already carries
 * its own.
 */
class OrderedRow extends Model
{
    protected $table = 'ordered_rows';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('ordered_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('grouping');
        $table->string('name');
        $table->string('created_at');
        // Nullable, for the null-ordering pins: id 1 and 3 are "unread" and 2 is not, so a null
        // order and a plain one disagree observably.
        $table->string('read_at')->nullable();
    });

    // created_at deliberately runs OPPOSITE to id, so a base ->latest() and any
    // table-stated order produce different row orders and the pins can tell
    // which one reached the database.
    OrderedRow::insert([
        ['id' => 1, 'grouping' => 'b', 'name' => 'Ada', 'created_at' => '2020-01-03 00:00:00', 'read_at' => null],
        ['id' => 2, 'grouping' => 'a', 'name' => 'Zoe', 'created_at' => '2020-01-02 00:00:00', 'read_at' => '2020-02-01 00:00:00'],
        ['id' => 3, 'grouping' => 'a', 'name' => 'Ada', 'created_at' => '2020-01-01 00:00:00', 'read_at' => null],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('ordered_rows');
});

/** @return list<int> The serialized rows' keys, in the order the table produced them. */
function orderedKeys(Table $table, Request $request = new Request): array
{
    app()->instance('request', $request);

    return array_map(intval(...), array_column($table->toNode()['props']['rows'], '_key'));
}

it('lets a clicked sort replace the base query ordering', function () {
    // The table's order must lead: appended behind a base ->latest(), the reader's chosen sort
    // would be a tiebreaker that never broke a tie, so the header would flip and the rows would
    // not move.
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query()->latest())
            ->columns([TextColumn::make('name')->sortable(), TextColumn::make('grouping')->sortable()]),
        Request::create('/rows', 'GET', ['sort' => 'grouping']),
    );

    // grouping asc, and NOT [1, 2, 3], which is what the base ->latest() gives.
    expect($keys)->toBe([2, 3, 1]);
});

it('leaves the base query ordering alone when the table states no order', function () {
    // The other half of the contract: the table only takes ownership of the
    // ordering when it has one to state. A table with no defaultSort and no
    // request sort hands the builder's own order straight through, which is what
    // makes a pre-ordered relation a usable data source.
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query()->latest())
            ->columns([TextColumn::make('name')->sortable()]),
    );

    expect($keys)->toBe([1, 2, 3]);
});

it('lets a declared default sort replace the base query ordering too', function () {
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query()->latest())
            ->columns([TextColumn::make('name')->sortable()])
            ->defaultSort('name', 'asc'),
    );

    // name asc with the id tie broken by nothing in particular, so assert only
    // what the ordering guarantees: both Adas precede Zoe.
    expect(array_slice($keys, 2))->toBe([2]);
});

it('emits exactly the ORDER BY the table states, with no base clause left behind', function () {
    // The row-order pins above would also pass if the base clause survived and
    // merely happened not to matter. This one reads the SQL.
    DB::enableQueryLog();

    orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query()->latest())
            ->columns([TextColumn::make('name')->sortable()]),
        Request::create('/rows', 'GET', ['sort' => '-name']),
    );

    $select = collect(DB::getQueryLog())
        ->pluck('query')
        ->first(static fn (string $sql): bool => str_contains($sql, 'order by'));

    DB::disableQueryLog();

    expect($select)->toContain('order by "name" desc')
        ->and($select)->not->toContain('created_at');
});

it('breaks ties with a declared secondary sort', function () {
    // "Unread first, newest within" is the case that was unsayable: a single
    // column/direction pair could state the grouping or the recency, never both.
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('grouping')->sortable(), TextColumn::make('name')->sortable()])
            ->defaultSort(['grouping' => 'asc', 'name' => 'desc']),
    );

    expect($keys)->toBe([2, 3, 1]);
});

it('keeps a declared secondary as the tiebreaker under a clicked sort', function () {
    // The composition rule: the click owns the primary slot, and every declared
    // pair it did not name follows in declaration order. Without it, clicking a
    // column with ties would scramble the rows inside each group on every
    // request, because nothing would order them.
    $table = fn (): Table => Table::make('rows')
        ->query(OrderedRow::query())
        ->columns([TextColumn::make('grouping')->sortable(), TextColumn::make('name')->sortable()])
        ->defaultSort(['grouping' => 'asc', 'name' => 'asc']);

    // grouping desc primary: b first, then the two a rows by the declared name asc.
    expect(orderedKeys($table(), Request::create('/rows', 'GET', ['sort' => '-grouping'])))->toBe([1, 3, 2]);

    // Clicking the SECOND declared column drops that pair (a column cannot be
    // ordered twice) and keeps the first as the tiebreaker: Ada before Ada by
    // grouping asc, then Zoe.
    expect(orderedKeys($table(), Request::create('/rows', 'GET', ['sort' => 'name'])))->toBe([3, 1, 2]);
});

it('admits the table\'s own key as a declared tiebreaker, in the direction it states', function () {
    // The key tiebreaker follows the primary's direction, as v5's does, so a descending primary
    // breaks its ties by the key descending. A consumer whose list breaks ties by the key ascending
    // under any primary (the trial consumer's ListTable, `uniqueColumn()`) states it as a declared member:
    // the key is no unseen order, it is the row's identity, which the table already orders by.
    $table = fn (array $order): Table => Table::make('rows')
        ->query(OrderedRow::query())
        ->columns([TextColumn::make('grouping')->sortable()])
        ->defaultSort($order);

    // The a rows (2, 3) tie on grouping: the implicit key tiebreaker follows `desc`...
    expect(orderedKeys($table(['grouping' => 'desc'])))->toBe([1, 3, 2])
        // ...and the declared one orders them by the key ascending.
        ->and(orderedKeys($table(['grouping' => 'desc', 'id' => 'asc'])))->toBe([1, 2, 3])
        ->and(orderedKeys($table(['grouping' => 'desc', 'id' => 'asc']), Request::create('/rows', 'GET', ['sort' => '-grouping'])))->toBe([1, 2, 3]);

    // Only the key: any other undeclared tiebreaker is still refused.
    expect(fn (): array => orderedKeys($table(['grouping' => 'desc', 'name' => 'asc'])))
        ->toThrow(InvalidArgumentException::class, 'The default sort column "name" is not a declared column.');
});

it('still refuses the key as the PRIMARY default sort when it is not a declared column', function () {
    // A primary is what the reader is told the rows are ordered by, so it stays a column they see.
    expect(fn (): array => orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('grouping')->sortable()])
            ->defaultSort(['id' => 'asc', 'grouping' => 'desc']),
    ))->toThrow(InvalidArgumentException::class, 'The default sort column "id" is not a declared column.');
});

it('serializes only the primary sort, so a secondary never becomes user state', function () {
    app()->instance('request', new Request);

    $props = Table::make('rows')
        ->query(OrderedRow::query())
        ->columns([TextColumn::make('grouping')->sortable(), TextColumn::make('name')->sortable()])
        ->defaultSort(['grouping' => 'asc', 'name' => 'desc'])
        ->toNode()['props'];

    // A secondary is a table declaration, not a reader's choice: it has no
    // header affordance, no URL parameter, and nothing for the renderer to draw.
    expect($props['sort'])->toBe(['column' => 'grouping', 'direction' => 'asc']);
});

it('still resolves a namespaced sort parameter into the same composition', function () {
    // The sort the composition reads comes from the table's own slice of the query string, so a
    // namespaced table must compose exactly as an unnamespaced one does.
    $keys = orderedKeys(
        Table::make('rows')
            ->queryStringIdentifier('rows')
            ->query(OrderedRow::query()->latest())
            ->columns([TextColumn::make('grouping')->sortable(), TextColumn::make('name')->sortable()])
            ->defaultSort(['grouping' => 'asc', 'name' => 'asc']),
        Request::create('/rows', 'GET', ['rows' => ['sort' => '-grouping']]),
    );

    expect($keys)->toBe([1, 3, 2]);
});

it('rejects a default sort direction that is neither asc nor desc, in either form', function () {
    expect(fn (): Table => Table::make('rows')->defaultSort('name', 'sideways'))
        ->toThrow(InvalidArgumentException::class, 'must be "asc" or "desc"')
        ->and(fn (): Table => Table::make('rows')->defaultSort(['name' => 'sideways']))
        ->toThrow(InvalidArgumentException::class, 'must be "asc" or "desc"');
});

it('rejects an empty pair list and a direction passed beside one', function () {
    expect(fn (): Table => Table::make('rows')->defaultSort([]))
        ->toThrow(InvalidArgumentException::class, 'at least one column')
        ->and(fn (): Table => Table::make('rows')->defaultSort(['name' => 'asc'], 'desc'))
        ->toThrow(InvalidArgumentException::class, 'carries its own direction');
});

// ---------------------------------------------------------------------------
// THE EXPRESSION VOCABULARY. Ordering by something a column name cannot say, stated as a bounded
// object rather than as SQL. An expression order composes through the same seam, so every pin
// above is also a pin on this.
// ---------------------------------------------------------------------------

/** @return array<string, Grammar> Every driver grammar Laravel ships, reached without connecting to anything. */
function orderGrammars(): array
{
    $grammars = [];

    foreach (['sqlite', 'mysql', 'mariadb', 'pgsql', 'sqlsrv'] as $driver) {
        $grammars[$driver] = DB::build(['driver' => $driver, 'database' => 'compilation'])->getQueryGrammar();
    }

    return $grammars;
}

/** The ORDER BY the table actually emitted, read off the query log rather than reconstructed. */
function emittedOrderBy(Table $table, Request $request = new Request): string
{
    // Flushed first: disableQueryLog() does not clear the log, so a second call
    // in one test would read back the FIRST call's query and pass on stale SQL.
    DB::flushQueryLog();
    DB::enableQueryLog();

    orderedKeys($table, $request);

    $sql = collect(DB::getQueryLog())
        ->pluck('query')
        ->first(static fn (string $query): bool => str_contains($query, 'order by')) ?? '';

    DB::disableQueryLog();

    // From "order by" up to the pagination bounds: limit and offset are applied
    // by paginate() and are not part of the order under test.
    $order = substr($sql, (int) strpos($sql, 'order by'));

    return trim((string) preg_replace('/ limit \\d+ offset \\d+$/', '', $order));
}

it('orders the null rows first, which no column and direction pair could say', function () {
    // The founding consumer. "Unread first, newest throughout": read_at IS NULL leads, and
    // created_at desc reaches every row rather than only the tied ones, which a tiebreaker behind
    // a total primary could not do.
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('read_at')->sortable(), TextColumn::make('created_at')->sortable()])
            ->defaultSort([SortExpression::column('read_at')->nullsFirst(), 'created_at' => 'desc']),
    );

    // Unread (1, 3) first, newest within; then the read row.
    expect($keys)->toBe([1, 3, 2]);
});

it('orders the null rows last, and the read group by the SECOND declared pair throughout', function () {
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('read_at')->sortable(), TextColumn::make('created_at')->sortable()])
            ->defaultSort([SortExpression::column('read_at')->nullsLast(), 'created_at' => 'desc']),
    );

    // The positive control for the pin above: the same declaration with the
    // nulls moved produces the OPPOSITE grouping, so "nulls first" is doing the
    // work rather than the row order happening to agree with it.
    expect($keys)->toBe([2, 1, 3]);
});

it('keeps the null ordering independent of the value direction, all four ways', function () {
    // Null placement and value direction are separate axes, which is the whole
    // reason the CASE is its own leading clause. Four declarations, four orders.
    $table = fn (SortExpression $expression): Table => Table::make('rows')
        ->query(OrderedRow::query())
        ->columns([TextColumn::make('read_at')->sortable(), TextColumn::make('created_at')->sortable()])
        ->defaultSort([$expression, 'created_at' => 'desc']);

    expect(orderedKeys($table(SortExpression::column('read_at')->ascending()->nullsFirst())))->toBe([1, 3, 2])
        ->and(orderedKeys($table(SortExpression::column('read_at')->descending()->nullsFirst())))->toBe([1, 3, 2])
        ->and(orderedKeys($table(SortExpression::column('read_at')->ascending()->nullsLast())))->toBe([2, 1, 3])
        ->and(orderedKeys($table(SortExpression::column('read_at')->descending()->nullsLast())))->toBe([2, 1, 3]);
});

it('orders by the first non-null value in a fallback chain', function () {
    // read_at where there is one, created_at otherwise: the read row's read_at
    // (2020-02) is later than every created_at (2020-01), so ascending puts the
    // two unread rows first BY AGE and the read row last. A plain read_at asc
    // could not say this, and neither could created_at asc.
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('read_at')->sortable()])
            ->defaultSort(SortExpression::coalesce('read_at', 'created_at')->ascending()),
    );

    expect($keys)->toBe([3, 1, 2]);
});

it('compiles the null order to ONE portable form on every driver Laravel ships', function () {
    // No driver branch and no version probe. NULLS FIRST is native only on SQLite 3.30+ and
    // Postgres 8.3+, MySQL and MariaDB have no such clause, and SQL Server refuses a bare `col IS
    // NULL` in ORDER BY because T-SQL restricts predicates to WHERE, HAVING, ON and CHECK. CASE
    // WHEN is the only shape that compiles on all five, so it is the only shape emitted. The
    // identifier quoting is the only per-driver difference.
    $expected = [
        'sqlite' => 'case when "read_at" is null then 0 else 1 end',
        'mysql' => 'case when `read_at` is null then 0 else 1 end',
        'mariadb' => 'case when `read_at` is null then 0 else 1 end',
        'pgsql' => 'case when "read_at" is null then 0 else 1 end',
        'sqlsrv' => 'case when [read_at] is null then 0 else 1 end',
    ];

    foreach (orderGrammars() as $driver => $grammar) {
        $clauses = SortExpression::column('read_at')->nullsFirst()->compile($grammar, ['read_at']);

        expect($clauses)->toHaveCount(2)
            ->and($clauses[0]['column'])->toBeInstanceOf(Expression::class)
            ->and($clauses[0]['column']->getValue($grammar))->toBe($expected[$driver])
            // The clause direction is fixed: the literals carry the placement.
            ->and($clauses[0]['direction'])->toBe('asc')
            // And the value clause stays a BARE column name, so a null order
            // composes exactly one fragment rather than two.
            ->and($clauses[1]['column'])->toBe('read_at');
    }
});

it('swaps only the two literals to move the nulls, on every driver', function () {
    foreach (orderGrammars() as $driver => $grammar) {
        $first = SortExpression::column('read_at')->nullsFirst()->compile($grammar, ['read_at'])[0]['column'];
        $last = SortExpression::column('read_at')->nullsLast()->compile($grammar, ['read_at'])[0]['column'];

        expect($first)->toBeInstanceOf(Expression::class)
            ->and($last)->toBeInstanceOf(Expression::class)
            ->and($first->getValue($grammar))->toContain('then 0 else 1 end')
            ->and($last->getValue($grammar))->toContain('then 1 else 0 end')
            // Same value tested either way: the placement is the only delta.
            ->and(str_replace(['then 0 else 1', 'then 1 else 0'], 'X', $first->getValue($grammar)))
            ->toBe(str_replace(['then 0 else 1', 'then 1 else 0'], 'X', $last->getValue($grammar)));
    }
});

it('compiles a fallback chain to COALESCE on every driver, never IFNULL or ISNULL', function () {
    // COALESCE is SQL-standard and the only one of the three every driver
    // implements: Postgres has no IFNULL, and SQL Server's ISNULL derives its
    // result type from the first argument alone rather than by standard type
    // precedence, so the two are not interchangeable even where both parse.
    $expected = [
        'sqlite' => 'coalesce("read_at", "created_at")',
        'mysql' => 'coalesce(`read_at`, `created_at`)',
        'mariadb' => 'coalesce(`read_at`, `created_at`)',
        'pgsql' => 'coalesce("read_at", "created_at")',
        'sqlsrv' => 'coalesce([read_at], [created_at])',
    ];

    foreach (orderGrammars() as $driver => $grammar) {
        $clauses = SortExpression::coalesce('read_at', 'created_at')->descending()->compile($grammar, ['read_at', 'created_at']);

        expect($clauses)->toHaveCount(1)
            ->and($clauses[0]['column'])->toBeInstanceOf(Expression::class)
            ->and($clauses[0]['column']->getValue($grammar))->toBe($expected[$driver])
            ->and($clauses[0]['direction'])->toBe('desc');
    }
});

it('tests the null-ness of the whole chain, not of its head', function () {
    // A chain with null ordering asks "is the COALESCE null", which is only true
    // when every member is. Testing the head instead would order rows by
    // whether their FIRST column was null, which is a different question and a
    // silently wrong answer.
    $grammar = orderGrammars()['sqlite'];

    $clauses = SortExpression::coalesce('read_at', 'created_at')->nullsLast()->compile($grammar, ['read_at', 'created_at']);

    expect($clauses)->toHaveCount(2)
        ->and($clauses[0]['column']->getValue($grammar))
        ->toBe('case when coalesce("read_at", "created_at") is null then 1 else 0 end')
        ->and($clauses[1]['column']->getValue($grammar))->toBe('coalesce("read_at", "created_at")');
});

it('composes no SQL at all for a plain column reference', function () {
    // The claim that matters for the security posture: the overwhelmingly
    // common order reaches the grammar as a bare name and never enters a
    // composed string, so the composition surface is exactly as small as the
    // vocabulary's two composing members.
    $grammar = orderGrammars()['sqlite'];

    foreach ([SortExpression::column('name'), SortExpression::column('name')->descending()] as $expression) {
        $clauses = $expression->compile($grammar, ['name']);

        expect($clauses)->toHaveCount(1)
            ->and($clauses[0]['column'])->toBe('name')
            ->and($clauses[0]['column'])->not->toBeInstanceOf(Expression::class);
    }
});

it('binds nothing in an ORDER BY, whichever member is used', function () {
    // The CASE literals are inlined 0 and 1 rather than bound, so the order contributes no
    // bindings, which is another way of saying no request value can reach it. Asserted against the
    // real query rather than against the fragment.
    DB::enableQueryLog();

    orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('read_at')->sortable(), TextColumn::make('name')->sortable()])
            ->defaultSort([SortExpression::coalesce('read_at', 'created_at')->nullsLast(), 'name' => 'asc']),
    );

    $logged = collect(DB::getQueryLog())->first(static fn (array $entry): bool => str_contains($entry['query'], 'order by'));

    DB::disableQueryLog();

    expect($logged['bindings'])->toBe([]);
});

it('emits the expression order and nothing the base query carried', function () {
    // The ownership contract holds for an expression order too: the base ->latest() is reordered
    // away rather than left in front of the CASE.
    $order = emittedOrderBy(
        Table::make('rows')
            ->query(OrderedRow::query()->latest())
            ->columns([TextColumn::make('read_at')->sortable(), TextColumn::make('name')->sortable()])
            ->defaultSort([SortExpression::column('read_at')->nullsFirst(), 'name' => 'asc']),
    );

    expect($order)->toBe('order by case when "read_at" is null then 0 else 1 end asc, "read_at" asc, "name" asc, "ordered_rows"."id" asc');
});

it('compiles a dot-path column inside an expression to the arrow form', function () {
    // A JSON path is a legitimate sort target, so the table qualifies the path before the
    // expression composes, and the grammar's own wrapJsonSelector does the escaping.
    $grammar = orderGrammars()['sqlite'];

    $clauses = SortExpression::column('data.title')->nullsLast()->compile($grammar, ['data->title']);

    expect($clauses[0]['column']->getValue($grammar))
        ->toContain('json_extract')
        ->and($clauses[1]['column'])->toBe('data->title');
});

// ---- THE PER-COLUMN OVERRIDE ----

it('lets a column define what ordering by it means, on a click and on a default alike', function () {
    // sortUsing() is the column's own definition, so it applies wherever the
    // column is ordered BY NAME. This is v5's behaviour (its default-sort string
    // path routes through the column's applySort too), verified at v5.6.7.
    $table = fn (): Table => Table::make('rows')
        ->query(OrderedRow::query())
        ->columns([
            TextColumn::make('read_at')->sortable(sortUsing: fn (string $direction): SortExpression => SortExpression::column('read_at')
                ->{$direction === 'desc' ? 'descending' : 'ascending'}()
                ->nullsLast()),
            TextColumn::make('created_at')->sortable(),
        ])
        ->defaultSort(['read_at' => 'asc', 'created_at' => 'desc']);

    // The DEFAULT names read_at, so the column's nulls-last definition applies.
    expect(orderedKeys($table()))->toBe([2, 1, 3]);

    // And a CLICK on the same column gets the same definition, at its direction.
    expect(orderedKeys($table(), Request::create('/rows', 'GET', ['sort' => '-read_at'])))->toBe([2, 1, 3]);
});

it('hands the closure the resolved direction and nothing else', function () {
    $seen = [];

    $table = Table::make('rows')
        ->query(OrderedRow::query())
        ->columns([
            TextColumn::make('read_at')->sortable(sortUsing: function (string $direction) use (&$seen): SortExpression {
                $seen[] = $direction;

                return SortExpression::column('read_at')->nullsFirst();
            }),
        ]);

    orderedKeys($table, Request::create('/rows', 'GET', ['sort' => '-read_at']));

    expect($seen)->toBe(['desc']);
});

it('leaves an author expression in defaultSort() literal, rather than deferring to the column', function () {
    // The precedence rule: a PLAIN reference defers to the column's definition,
    // and an expression states the order literally. Without the split there
    // would be no way to override a column's own sort from a defaultSort().
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([
                TextColumn::make('read_at')->sortable(sortUsing: fn (): SortExpression => SortExpression::column('read_at')->nullsLast()),
                TextColumn::make('created_at')->sortable(),
            ])
            // nullsFirst stated here WINS over the column's nullsLast.
            ->defaultSort([SortExpression::column('read_at')->nullsFirst(), 'created_at' => 'desc']),
    );

    expect($keys)->toBe([1, 3, 2]);
});

it('keeps the wire sort reporting the reader clicked column, whatever the expression orders by', function () {
    // The header affordance is a column and a direction, always. A column whose
    // sortUsing() returns a CHAIN must still report the column the reader
    // clicked, or the arrow would move to a header nobody touched.
    app()->instance('request', Request::create('/rows', 'GET', ['sort' => '-read_at']));

    $props = Table::make('rows')
        ->query(OrderedRow::query())
        ->columns([
            TextColumn::make('read_at')->sortable(sortUsing: fn (): SortExpression => SortExpression::coalesce('created_at', 'read_at')),
            TextColumn::make('created_at')->sortable(),
        ])
        ->toNode()['props'];

    expect($props['sort'])->toBe(['column' => 'read_at', 'direction' => 'desc']);
});

it('reports an expression default primary on the wire as a plain column and direction', function () {
    app()->instance('request', new Request);

    $props = Table::make('rows')
        ->query(OrderedRow::query())
        ->columns([TextColumn::make('read_at')->sortable(), TextColumn::make('created_at')->sortable()])
        ->defaultSort([SortExpression::coalesce('read_at', 'created_at')->descending()->nullsLast(), 'created_at' => 'desc'])
        ->toNode()['props'];

    // The chain's primary column and its direction, and nothing about how the
    // SQL was composed: the renderer has no use for it and never receives it.
    expect($props['sort'])->toBe(['column' => 'read_at', 'direction' => 'desc']);
});

// ---- RENDER EQUALS RESOLUTION ----

it('applies no ordering at all in the resolution query, expression or otherwise', function () {
    // Ordering is not omitted from resolution by convention, it is absent from the code path:
    // filteredQuery() reaches the builder through searchedAndFilteredQuery(), which applies search
    // and filters and never calls applyOrder().
    $table = Table::make('rows')
        ->query(OrderedRow::query())
        ->columns([TextColumn::make('read_at')->sortable(), TextColumn::make('created_at')->sortable()])
        ->selectable()
        ->defaultSort([SortExpression::column('read_at')->nullsFirst(), 'created_at' => 'desc']);

    expect($table->filteredQuery(new Request)?->toSql())->not->toContain('order by');

    // THE POSITIVE CONTROL the suppression doctrine asks for: the same table's
    // RENDER does order by the expression, so the absence above is a property of
    // the resolution path rather than of a feature that quietly stopped working.
    expect(emittedOrderBy($table))->toContain('case when "read_at" is null');
});

it('resolves the same key set whether or not an expression order is declared', function () {
    // Ordering cannot affect resolution SEMANTICS, because a resolution is a
    // SET: matchingKeys() plucks the key column, and the survivor computation
    // walks the client's submitted order rather than the query's.
    $columns = [TextColumn::make('read_at')->sortable(), TextColumn::make('created_at')->sortable()];

    $unordered = Table::make('rows')->query(OrderedRow::query())->columns($columns)->selectable();

    $ordered = Table::make('rows')
        ->query(OrderedRow::query())
        ->columns($columns)
        ->selectable()
        ->defaultSort([SortExpression::column('read_at')->nullsFirst(), 'created_at' => 'desc']);

    $keys = $unordered->matchingKeys(new Request);

    expect($keys)->toBe(['1', '2', '3'])
        ->and($ordered->matchingKeys(new Request))->toBe($keys);
});

// ---- REFUSALS: everything outside the vocabulary ----

it('refuses a direction passed beside an expression, which carries its own', function () {
    expect(fn (): Table => Table::make('rows')->defaultSort(SortExpression::column('name'), 'desc'))
        ->toThrow(InvalidArgumentException::class, 'carries its own direction');
});

it('refuses an expression hiding under a column key, which it already carries', function () {
    expect(fn (): Table => Table::make('rows')->defaultSort(['name' => SortExpression::column('name')->nullsFirst()]))
        ->toThrow(InvalidArgumentException::class, 'stands on its own');
});

it('refuses two members ordering the same column', function () {
    // The property the map key gave for free, kept now that an expression can
    // stand beside a pair: the second clause over a column can never do
    // anything, so declaring one is a mistake rather than a preference.
    expect(fn (): Table => Table::make('rows')->defaultSort([SortExpression::column('name')->nullsFirst(), 'name' => 'desc']))
        ->toThrow(InvalidArgumentException::class, '"name" is named twice');
});

it('refuses a fallback chain with nothing to fall back to', function () {
    expect(fn (): SortExpression => SortExpression::coalesce('due_date'))
        ->toThrow(InvalidArgumentException::class, 'needs at least one more column');
});

it('refuses a column name that is not an identifier, and names the escape hatch', function () {
    // The vocabulary's boundary. A key that cannot be a plain identifier or a
    // JSON path is not escaped into submission: it is refused, with the message
    // pointing at the base query, where composing SQL is the author's to do.
    expect(fn (): array => orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('read_at) or 1=1 --')->sortable()])
            ->defaultSort(SortExpression::column('read_at) or 1=1 --')->nullsFirst()),
    ))->toThrow(InvalidArgumentException::class, 'must be a plain identifier');
});

it('refuses a sortUsing closure that returns anything but an expression', function () {
    expect(fn (): array => orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('read_at')->sortable(sortUsing: fn (): string => 'read_at desc')]),
        Request::create('/rows', 'GET', ['sort' => 'read_at']),
    ))->toThrow(InvalidArgumentException::class, 'must return a SortExpression');
});

it('refuses sortUsing on a column that declares itself unsortable', function () {
    // A silent no-op on a query surface is worse than a loud construction
    // failure: the closure would simply never run.
    expect(fn (): TextColumn => TextColumn::make('read_at')->sortable(false, fn (): SortExpression => SortExpression::column('read_at')))
        ->toThrow(InvalidArgumentException::class, 'could never run');
});

it('still refuses an undeclared PRIMARY column, and admits an undeclared fallback', function () {
    // The guard's reason is that a reader cannot see what they are ordered by,
    // which is true of a primary and false of a fallback: a fallback is a value
    // no column shows, so requiring it declared would mean declaring a column
    // purely to order by it.
    expect(fn (): array => orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('name')->sortable()])
            ->defaultSort(SortExpression::column('read_at')->nullsFirst()),
    ))->toThrow(InvalidArgumentException::class, 'is not a declared column');

    expect(orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('read_at')->sortable()])
            ->defaultSort(SortExpression::coalesce('read_at', 'created_at')->ascending()),
    ))->toBe([3, 1, 2]);
});

// ---- NULLNESS: the founding consumer's own member ----

it('ranks by null-ness alone, so the secondary reaches EVERY row', function () {
    // nullness() emits the null rank and no value clause, so created_at desc orders the null group
    // and the valued group rather than only the group that ties.
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('read_at')->sortable(), TextColumn::make('created_at')->sortable()])
            ->defaultSort([SortExpression::nullness('read_at'), 'created_at' => 'desc']),
    );

    // Unread (1, 3) newest first, then the read row.
    expect($keys)->toBe([1, 3, 2]);
});

it('separates null-ness ordering from null PLACEMENT, which is the reason both exist', function () {
    // The distinction the demo found. Both declarations put the null rows first;
    // they differ in what happens to the rows that HAVE a value, and that is the
    // whole of the difference between a limitation and a feature.
    $rows = fn (SortExpression $expression): string => emittedOrderBy(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('read_at')->sortable(), TextColumn::make('created_at')->sortable()])
            ->defaultSort([$expression, 'created_at' => 'desc']),
    );

    // A PLACEMENT still orders by the value, so read_at is total on the valued
    // rows and created_at can only break a tie behind it.
    expect($rows(SortExpression::column('read_at')->nullsFirst()))
        ->toBe('order by case when "read_at" is null then 0 else 1 end asc, "read_at" asc, "created_at" desc, "ordered_rows"."id" asc');

    // NULL-NESS emits the rank and stops, so created_at is the order within both
    // groups. One clause fewer, and a different meaning rather than a shorter one.
    expect($rows(SortExpression::nullness('read_at')))
        ->toBe('order by case when "read_at" is null then 0 else 1 end asc, "created_at" desc, "ordered_rows"."id" asc');
});

it('flips which rank leads without introducing a value order', function () {
    $order = emittedOrderBy(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('read_at')->sortable(), TextColumn::make('created_at')->sortable()])
            ->defaultSort([SortExpression::nullness('read_at')->nullsLast(), 'created_at' => 'desc']),
    );

    expect($order)->toBe('order by case when "read_at" is null then 1 else 0 end asc, "created_at" desc, "ordered_rows"."id" asc');
});

it('refuses a direction on a nullness order, which has no values to run either way', function () {
    // A silent no-op on a query surface is the failure mode this refuses: an
    // author writing ->descending() here would reasonably expect it to reverse
    // something, and nothing would move.
    expect(fn (): SortExpression => SortExpression::nullness('read_at')->descending())
        ->toThrow(InvalidArgumentException::class, 'has nothing to apply')
        ->and(fn (): SortExpression => SortExpression::nullness('read_at')->ascending())
        ->toThrow(InvalidArgumentException::class, 'has nothing to apply');
});

it('compiles a nullness order to exactly one clause on every driver', function () {
    foreach (orderGrammars() as $driver => $grammar) {
        $clauses = SortExpression::nullness('read_at')->compile($grammar, ['read_at']);

        expect($clauses)->toHaveCount(1)
            ->and($clauses[0]['column'])->toBeInstanceOf(Expression::class)
            ->and($clauses[0]['direction'])->toBe('asc');
    }
});

it('does not defer a nullness order to the column own sortUsing', function () {
    // Only a PLAIN reference defers. A nullness order states the order
    // literally, exactly as a placement or a chain does.
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([
                TextColumn::make('read_at')->sortable(sortUsing: fn (): SortExpression => SortExpression::column('read_at')->nullsLast()),
                TextColumn::make('created_at')->sortable(),
            ])
            ->defaultSort([SortExpression::nullness('read_at'), 'created_at' => 'desc']),
    );

    expect($keys)->toBe([1, 3, 2]);
});

// ---------------------------------------------------------------------------
// THE KEY TIEBREAKER. Every order above is total, because the model's primary key is appended
// behind it. The pins below are the ones that can tell a tiebreaker from a sort: a tying order,
// whose rows have no guaranteed sequence at all without one.
// ---------------------------------------------------------------------------

it('breaks a tying sort with the primary key, so the order is total', function () {
    // ids 1 and 3 are both "Ada", so `name asc` alone leaves their sequence to the
    // database. This is the whole reason the tiebreaker exists.
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('name')->sortable()])
            ->defaultSort('name'),
    );

    expect($keys)->toBe([1, 3, 2]);
});

it('breaks the tie in the direction of the sort, as v5 does', function () {
    // The tiebreaker follows the active primary rather than being fixed at asc,
    // so the two page boundaries of a descending sort agree with each other.
    $keys = orderedKeys(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('name')->sortable()])
            ->defaultSort('name', 'desc'),
    );

    expect($keys)->toBe([2, 3, 1]);
});

it('appends the key behind EVERY declared tiebreaker, never in front of one', function () {
    $sql = emittedOrderBy(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('grouping')->sortable(), TextColumn::make('name')->sortable()])
            ->defaultSort(['grouping' => 'asc', 'name' => 'desc']),
    );

    expect($sql)->toContain('order by "grouping" asc, "name" desc, "ordered_rows"."id" asc');
});

it('appends the key behind a base ordering the table did not state, without reordering it', function () {
    // A table with nothing to state does not reorder the base query: the base ->latest() keeps the
    // first slot and the key only settles what it leaves tying. Both halves are asserted, because
    // the SQL alone would pass if the clauses had swapped places.
    $table = fn (): Table => Table::make('rows')
        ->query(OrderedRow::query()->latest())
        ->columns([TextColumn::make('name')->sortable()]);

    expect(emittedOrderBy($table()))->toContain('order by "created_at" desc, "ordered_rows"."id" asc')
        ->and(orderedKeys($table()))->toBe([1, 2, 3]);
});

it('emits no key clause at all when the tiebreaker is turned off', function () {
    // A row-order assertion cannot pin this: with the tiebreaker gone the tying
    // rows have no guaranteed sequence, which is exactly the hazard the docs name.
    // So the pin reads the SQL, and the positive control is the test above.
    $sql = emittedOrderBy(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('name')->sortable()])
            ->defaultSort('name')
            ->defaultKeySort(false),
    );

    expect($sql)->toContain('order by "name" asc')
        ->and($sql)->not->toContain('"id"');
});

it('resolves the tiebreaker condition through a closure, as v5 evaluates its own', function () {
    $sql = emittedOrderBy(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('name')->sortable()])
            ->defaultSort('name')
            ->defaultKeySort(fn (): bool => false),
    );

    expect($sql)->not->toContain('"id"');
});

it('does not order the key twice when the order already reaches it', function () {
    // Both of v5's checks: the unqualified name an author writes, and the qualified
    // name the tiebreaker would append. One clause, not two.
    $sql = emittedOrderBy(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('id')->sortable()])
            ->defaultSort('id', 'desc'),
    );

    expect($sql)->toContain('order by "id" desc')
        ->and(substr_count($sql, 'id'))->toBe(1);
});

it('does not order the key twice when the base query already ordered it', function () {
    $sql = emittedOrderBy(
        Table::make('rows')
            ->query(OrderedRow::query()->orderBy('ordered_rows.id', 'desc'))
            ->columns([TextColumn::make('name')->sortable()]),
    );

    expect($sql)->toContain('order by "ordered_rows"."id" desc')
        ->and(substr_count($sql, 'id'))->toBe(1);
});

it('keeps the tiebreaker behind an expression order rather than treating it as one', function () {
    // An expression compiles to a raw clause, which cannot be the key order, so the key is still
    // appended behind it and the null grouping survives.
    $sql = emittedOrderBy(
        Table::make('rows')
            ->query(OrderedRow::query())
            ->columns([TextColumn::make('read_at')->sortable()])
            ->defaultSort(SortExpression::column('read_at')->nullsFirst()),
    );

    expect($sql)->toContain('"ordered_rows"."id" asc')
        ->and($sql)->toContain('case when');
});
