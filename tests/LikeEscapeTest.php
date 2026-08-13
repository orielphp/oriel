<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Support\LikeExpression;
use Oriel\Oriel\Schema\Support\LikeTerm;

/**
 * ADR-0063. The LIKE escape, asserted at the two levels the fix needs and no
 * others.
 *
 * The RESULTS surface lives beside each search feature it belongs to
 * (SearchTailTest for the table, SelectBreadthTest for the form select,
 * RelationManagerTest for the picker, GlobalSearchTest for the palette,
 * QueryBuilderTest for the constraint), because that is where a reader's term
 * enters. What lives HERE is the part none of those can see: that the one
 * template compiles correctly on all five drivers Oriel asserts SQL for, and
 * that a term is neutralised the same way whatever the engine.
 *
 * Only SQLite can be exercised live. The other four are asserted at the compiled
 * SQL, through the mechanism ADR-0045 established for exactly this question:
 * `DB::build()` produces a real Connection and Grammar from a config array
 * without ever opening a PDO handle, since Laravel realises the handle lazily and
 * nothing here executes a query.
 */
class LeWidget extends Model
{
    protected $table = 'le_widgets';

    public $timestamps = false;

    protected $guarded = [];

    /** @var array<string, string> */
    protected $casts = ['meta' => 'array'];
}

/**
 * The four non-SQLite drivers as named connections, so a query can be BUILT on
 * each one's grammar. No PDO handle is ever realised: Laravel resolves it lazily
 * and nothing below executes.
 */
beforeEach(function () {
    foreach (['mysql', 'mariadb', 'pgsql', 'sqlsrv'] as $driver) {
        config()->set("database.connections.le_{$driver}", ['driver' => $driver, 'database' => 'compilation', 'prefix' => '']);
    }

    Schema::create('le_widgets', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->text('meta')->nullable();
    });

    LeWidget::insert([
        ['id' => 1, 'name' => 'plain', 'meta' => json_encode(['tag' => 'plain'])],
        ['id' => 2, 'name' => 'ten%off', 'meta' => json_encode(['tag' => 'ten%off'])],
        ['id' => 3, 'name' => 'a_b', 'meta' => json_encode(['tag' => 'a_b'])],
        ['id' => 4, 'name' => 'bang!', 'meta' => json_encode(['tag' => 'bang!'])],
        ['id' => 5, 'name' => 'back\\slash', 'meta' => json_encode(['tag' => 'back\\slash'])],
        ['id' => 6, 'name' => 'range[a]', 'meta' => json_encode(['tag' => 'range[a]'])],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('le_widgets');
});

/**
 * The five drivers ADR-0045 asserts SQL for, each as a real grammar with no
 * connection behind it.
 *
 * @return array<string, Grammar>
 */
function likeGrammars(): array
{
    $grammars = [];

    foreach (['sqlite', 'mysql', 'mariadb', 'pgsql', 'sqlsrv'] as $driver) {
        $grammars[$driver] = DB::build(['driver' => $driver, 'database' => 'compilation'])->getQueryGrammar();
    }

    return $grammars;
}

/** @return list<string> */
function leNames(string $term, string $column = 'name'): array
{
    $query = LeWidget::query()->orderBy('id');

    LikeTerm::contains($query, $column, $term);

    /** @var list<string> */
    return $query->pluck('name')->all();
}

// --- The term ------------------------------------------------------------

it('neutralises the three metacharacters it owns, and nothing else', function () {
    $query = LeWidget::query();

    expect(LikeTerm::escape('100%', $query))->toBe('100!%')
        ->and(LikeTerm::escape('a_b', $query))->toBe('a!_b')
        // The escape character is escaped too, or a term containing it would
        // emit a dangling escape.
        ->and(LikeTerm::escape('bang!', $query))->toBe('bang!!')
        // A backslash is ordinary text under an explicit ESCAPE clause, so it
        // passes through untouched. It did NOT under the old posture, which wrote
        // a backslash as the escape and therefore had to escape it.
        ->and(LikeTerm::escape('back\\slash', $query))->toBe('back\\slash')
        ->and(LikeTerm::escape('ordinary', $query))->toBe('ordinary');
});

it('escapes an already-escaped-looking term exactly once per character', function () {
    // The single-pass property: `strtr()` never re-examines what it wrote, so the
    // escape this call introduces is not escaped again. A str_replace()
    // implementation ordering `%` before the escape character would return
    // `!!%` here and match nothing.
    expect(LikeTerm::escape('!%', LeWidget::query()))->toBe('!!!%');
});

it('escapes a character range only on SQL Server, where it is a metacharacter', function () {
    // `[a]` is a live wildcard on SQL Server and ordinary text on the other four,
    // so escaping it everywhere would put an escape before a non-wildcard on
    // engines whose behaviour there is undocumented.
    expect(LikeTerm::escape('range[a]', LeWidget::on('le_sqlsrv')))->toBe('range![a]');

    // The controls: every other driver leaves it alone, including the two whose
    // grammars are siblings of one another.
    foreach (['le_mysql', 'le_mariadb', 'le_pgsql'] as $connection) {
        expect(LikeTerm::escape('range[a]', LeWidget::on($connection)))->toBe('range[a]');
    }

    expect(LikeTerm::escape('range[a]', LeWidget::query()))->toBe('range[a]');

    // And the clause still says `escape '!'` on SQL Server, so the extra
    // metacharacter rides the same template rather than a second one.
    $query = LeWidget::on('le_sqlsrv');
    LikeTerm::contains($query, 'name', 'range[a]');

    expect($query->toSql())->toContain('[name] like ? escape \'!\'')
        ->and($query->getBindings())->toBe(['%range![a]%']);
});

it('refuses a column carrying a placeholder, which would shift every later binding', function () {
    // The construction guard SubqueryExpression's bindings guard is modelled on:
    // the thing this composition cannot survive, refused where it is composed
    // rather than asserted in a comment.
    expect(fn (): LikeExpression => LikeExpression::for(
        LeWidget::query()->getQuery()->getGrammar(),
        'name = ? or 1',
    ))->toThrow(InvalidArgumentException::class, 'no binding behind it');

    // The positive control: an ordinary column, and the JSON path, both compose.
    expect(LikeExpression::for(LeWidget::query()->getQuery()->getGrammar(), 'name')->getValue(LeWidget::query()->getQuery()->getGrammar()))
        ->toBe('"name" like ? escape \'!\'');
});

// --- The clause, per driver ----------------------------------------------

it('emits one template on every driver, byte-identical to the fluent form but for the clause', function () {
    foreach (likeGrammars() as $driver => $grammar) {
        $connection = DB::build(['driver' => $driver, 'database' => 'compilation']);

        foreach (['le_widgets.name', 'meta->tag'] as $column) {
            $fluent = $connection->query()->from('le_widgets')->where($column, 'like', '%x%')->toSql();

            $raw = $connection->query()->from('le_widgets')->whereRaw(
                $grammar->wrap($column)
                    .($grammar instanceof PostgresGrammar ? '::text' : '')
                    .' like ? escape '.$grammar->quoteString(LikeTerm::ESCAPE),
                ['%x%'],
            )->toSql();

            expect(str_replace(" escape '!'", '', $raw))
                ->toBe($fluent, "{$driver} / {$column}: the escaped clause diverged from the fluent form");
        }
    }
});

it('keeps each driver its own JSON arrow compilation, which a naive raw clause would lose', function () {
    // The filing that raised this defect expected a raw clause to cost the
    // dotted-path branch its arrow form. Reusing Grammar::wrap() is what keeps
    // it, and this is the assertion that says so per driver.
    $arrows = [];

    foreach (likeGrammars() as $driver => $grammar) {
        $arrows[$driver] = $grammar->wrap('meta->tag');
    }

    expect($arrows)->toBe([
        'sqlite' => 'json_extract("meta", \'$."tag"\')',
        'mysql' => 'json_unquote(json_extract(`meta`, \'$."tag"\'))',
        'mariadb' => 'json_value(`meta`, \'$."tag"\')',
        'pgsql' => '"meta"->>\'tag\'',
        'sqlsrv' => 'json_value([meta], \'$."tag"\')',
    ]);
});

it('carries the Postgres text cast the fluent form applies, and carries it nowhere else', function () {
    // PostgresGrammar::whereBasic() casts the operand of any LIKE to text. A raw
    // clause that dropped it would change behaviour on one driver only, which is
    // the kind of divergence no SQLite-only suite can see.
    expect(DB::build(['driver' => 'pgsql', 'database' => 'compilation'])->query()->from('le_widgets')->where('name', 'like', '%x%')->toSql())
        ->toContain('"name"::text like ?');

    $query = LeWidget::on('le_pgsql');
    LikeTerm::contains($query, 'name', 'x');

    expect($query->toSql())->toContain('"name"::text like ? escape \'!\'');

    // And the control: the cast is Postgres's alone.
    $mysqlQuery = LeWidget::on('le_mysql');
    LikeTerm::contains($mysqlQuery, 'name', 'x');

    expect($mysqlQuery->toSql())->toContain('`name` like ? escape \'!\'')
        ->and($mysqlQuery->toSql())->not->toContain('::text');
});

it('emits a single-byte escape literal, which is the whole reason the character is not a backslash', function () {
    // SQLite rejects a two-byte escape outright and MySQL cannot parse a
    // one-byte backslash inside a string literal, so a backslash escape cannot be
    // one portable literal. quoteString() does not escape, so what it emits is
    // what the engine parses.
    foreach (likeGrammars() as $driver => $grammar) {
        expect($grammar->quoteString(LikeTerm::ESCAPE))->toBe("'!'", "{$driver} quoted the escape character unexpectedly");
    }
});

// --- The results, live on SQLite ----------------------------------------

it('matches each metacharacter literally against real rows', function () {
    expect(leNames('%'))->toBe(['ten%off'])
        ->and(leNames('_'))->toBe(['a_b'])
        ->and(leNames('!'))->toBe(['bang!'])
        // Untouched by the escape, and matching only its own row.
        ->and(leNames('\\'))->toBe(['back\\slash'])
        // Ordinary text still matches: the positive control every narrowing above
        // needs, since a search that returned nothing would satisfy them all.
        ->and(leNames('plain'))->toBe(['plain']);
});

it('matches a metacharacter literally through a JSON arrow path too', function () {
    // The dotted-path branch compiles through wrap() rather than through a plain
    // qualified column, so it needs its own live pin.
    expect(leNames('%', 'meta->tag'))->toBe(['ten%off'])
        ->and(leNames('_', 'meta->tag'))->toBe(['a_b']);
});

it('leaves a range literal alone on the engines where it is not a wildcard', function () {
    // The SQL Server conditional must not change SQLite's answer.
    expect(leNames('range[a]'))->toBe(['range[a]']);
});
