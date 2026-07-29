<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;
use InvalidArgumentException;

/**
 * The composed half of an author-supplied order (ADR-0045), and the second place
 * in Oriel that composes SQL rather than binding it. Its sibling is
 * AggregateExpression, whose reasoning applies here unchanged and for a sharper
 * reason: ordering is the one query surface that takes a REQUEST parameter.
 *
 * A `?sort=` value selects among the columns an author marked sortable() and can
 * never become part of a composed string (ADR-0011 D3). What this class composes
 * comes from exactly two places, neither of which a request can reach: column
 * keys the author declared, and the fixed literals below. There is no template
 * parameter, no author-supplied SQL, and no way to add one, which is what makes
 * "the vocabulary refuses raw SQL" a property rather than a convention.
 *
 * SortExpression is the author-facing declaration; this is what it compiles to,
 * and only when it has to. A plain column reference with no null ordering
 * compiles to no SQL at all: it stays a bare `orderBy('read_at', 'asc')` and
 * never arrives here.
 */
final readonly class OrderExpression implements Expression
{
    private function __construct(private string $sql) {}

    /**
     * `coalesce(<wrapped>, <wrapped>, ...)` over a fallback chain: the first
     * non-null value in the chain is what the row orders by. COALESCE rather
     * than IFNULL or ISNULL because it is the only one of the three that every
     * driver Laravel ships a grammar for implements, verified 2026-07-29.
     *
     * @param  list<string>  $columns  two or more query-qualified column names
     */
    public static function fallbackChain(Grammar $grammar, array $columns): self
    {
        if (count($columns) < 2) {
            throw new InvalidArgumentException('A fallback chain needs two or more columns.');
        }

        return new self(self::value($grammar, $columns));
    }

    /**
     * The null-ordering clause: `case when <value> is null then 0 else 1 end`,
     * always ordered ASCENDING, with the two literals swapped to move the nulls.
     *
     * ONE PORTABLE FORM ON EVERY DRIVER, elected deliberately (ADR-0045 O1a).
     * `NULLS FIRST` / `NULLS LAST` is native only on SQLite 3.30 and later and
     * on PostgreSQL 8.3 and later; MySQL, MariaDB and SQL Server have no such
     * clause at all, and SQL Server additionally refuses a bare `col IS NULL` as
     * an ORDER BY expression, since T-SQL restricts predicates to WHERE, HAVING,
     * ON and CHECK. CASE WHEN is therefore the only shape that compiles
     * everywhere, and emitting it unconditionally buys a single SQL shape, a
     * single assertion shape, and no runtime version probe, at the cost of an
     * index PostgreSQL could otherwise have used for a native null order. The
     * row order is identical either way; only the plan differs.
     *
     * @param  list<string>  $columns  one or more query-qualified column names
     */
    public static function nullOrder(Grammar $grammar, array $columns, bool $nullsFirst): self
    {
        return new self(sprintf(
            'case when %s is null then %d else %d end',
            self::value($grammar, $columns),
            $nullsFirst ? 0 : 1,
            $nullsFirst ? 1 : 0,
        ));
    }

    public function getValue(Grammar $grammar): string
    {
        return $this->sql;
    }

    /**
     * The value being ordered by: one wrapped column, or a COALESCE over the
     * chain. Shared so the null-ordering clause tests the same value the order
     * clause ranks, rather than a second composition that could drift from it.
     *
     * @param  list<string>  $columns
     */
    private static function value(Grammar $grammar, array $columns): string
    {
        $wrapped = array_map(
            static fn (string $column): string => $grammar->wrap(self::identifier($column)),
            $columns,
        );

        return count($wrapped) === 1
            ? $wrapped[0]
            : 'coalesce('.implode(', ', $wrapped).')';
    }

    /**
     * Throws loudly rather than sanitizing, exactly as AggregateExpression does.
     * A column name here is author written, so one that is not an identifier
     * means the author asked to order by something this vocabulary does not
     * express, and quietly escaping it would hide that rather than report it.
     *
     * The arrow form is admitted because a JSON path is a legitimate sort target
     * (ADR-0035 amendment DB2): the table has already compiled `data.title` to
     * `data->title` by the time it reaches here, and the grammar's own
     * wrapJsonSelector does the escaping. Each segment either side of an arrow
     * is held to the same plain-identifier shape.
     */
    private static function identifier(string $name): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(->[A-Za-z_][A-Za-z0-9_]*)*$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'The column "%s" cannot be ordered by: a column named in a sort expression must be a plain identifier, optionally a JSON path. Order by it in your table\'s base query instead, where composing SQL is yours to do.',
                $name,
            ));
        }

        return $name;
    }
}
