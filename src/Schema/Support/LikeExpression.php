<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use InvalidArgumentException;

/**
 * One `<column> LIKE ? ESCAPE '!'` predicate, composed (ADR-0063).
 *
 * The third place Oriel composes SQL rather than binding it, and it is a named
 * type for the reason `AggregateExpression` and `SubqueryExpression` are: a bare
 * `whereRaw($composed)` reads like every other raw call, where a named type keeps
 * the provenance visible and gives the boundary somewhere to live.
 *
 * WHAT IS COMPOSED, AND WHAT CANNOT BE. Exactly one thing reaches the SQL: the
 * COLUMN, and it arrives already grammar-wrapped by Laravel's own
 * `Grammar::wrap()`, from an author-declared schema key that every caller has
 * already resolved through `RelationPath`, `qualifyColumn()` or the
 * JSON-or-refuse branch. The reader's term never does — it is bound, which is the
 * whole point of the exercise, since an interpolated term is what made a search
 * for `%` match every row in the first place. That is the ADR-0011 D3 boundary
 * holding while SQL is being composed.
 *
 * The construction ENFORCES the part that can be enforced, as SubqueryExpression
 * does with its bindings guard: a column carrying a `?` is refused. Such a column
 * would add a placeholder the caller has no binding for, silently shifting every
 * later binding in the query by one and comparing against the wrong values. No
 * caller can produce one today; if one ever can, it fails here rather than
 * quietly returning wrong rows.
 */
final readonly class LikeExpression implements Expression
{
    private function __construct(private string $sql) {}

    /**
     * $grammar is the QUERY grammar, so the Postgres check below sees the class
     * that actually carries the cast.
     */
    public static function for(Grammar $grammar, string $column): self
    {
        if (str_contains($column, '?')) {
            throw new InvalidArgumentException('A LIKE column may not contain "?": it would add a placeholder with no binding behind it and shift every later binding in the query.');
        }

        // Postgres casts the operand of any LIKE to text, and Laravel's own
        // PostgresGrammar::whereBasic() is where that happens, so this carries it
        // or silently drops something the fluent form applies. It is the only
        // per-driver difference in the template, and it mirrors the framework
        // rather than inventing a dialect.
        $operand = $grammar->wrap($column).($grammar instanceof PostgresGrammar ? '::text' : '');

        return new self($operand.' like ? escape '.$grammar->quoteString(LikeTerm::ESCAPE));
    }

    public function getValue(Grammar $grammar): string
    {
        return $this->sql;
    }
}
