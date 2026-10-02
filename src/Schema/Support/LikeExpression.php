<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use InvalidArgumentException;

/**
 * One `<column> LIKE ? ESCAPE '!'` predicate, composed, as a named type for the reason
 * `AggregateExpression` and `SubqueryExpression` are: a bare `whereRaw($composed)` reads like
 * every other raw call.
 *
 * Only the column reaches the SQL, already wrapped by Laravel's `Grammar::wrap()` from an
 * author-declared key every caller has resolved. The reader's term is bound, never interpolated;
 * an interpolated term is what made a search for `%` match every row.
 *
 * `$lowered` wraps the operand in `lower()`, which the caller pairs with a lowered term.
 *
 * A column carrying a `?` is refused: it would add a placeholder with no binding and shift every
 * later binding in the query by one.
 */
final readonly class LikeExpression implements Expression
{
    private function __construct(private string $sql) {}

    /**
     * $grammar is the query grammar, so the Postgres check below sees the class that carries the
     * cast.
     */
    public static function for(Grammar $grammar, string $column, bool $lowered = false): self
    {
        if (str_contains($column, '?')) {
            throw new InvalidArgumentException('A LIKE column may not contain "?": it would add a placeholder with no binding behind it and shift every later binding in the query.');
        }

        // Postgres casts any LIKE operand to text in Laravel's PostgresGrammar::whereBasic(), so
        // this carries the cast rather than silently dropping what the fluent form applies. It is
        // the only per-driver difference in the template.
        $operand = $grammar->wrap($column).($grammar instanceof PostgresGrammar ? '::text' : '');

        if ($lowered) {
            $operand = "lower({$operand})";
        }

        return new self($operand.' like ? escape '.$grammar->quoteString(LikeTerm::ESCAPE));
    }

    public function getValue(Grammar $grammar): string
    {
        return $this->sql;
    }
}
