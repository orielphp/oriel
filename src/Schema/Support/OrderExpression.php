<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;
use InvalidArgumentException;

/**
 * The composed half of an author-supplied order, where Oriel composes SQL rather than binding it,
 * as AggregateExpression does, with a sharper reason: ordering is the one query surface that takes
 * a request parameter.
 *
 * A `?sort=` value selects among the columns an author marked sortable() and never becomes part of
 * a composed string. What this composes comes only from author-declared column keys and the fixed
 * literals below: no template parameter, no author SQL, and no way to add one, which makes "the
 * vocabulary refuses raw SQL" a property rather than a convention.
 *
 * SortExpression is the author-facing declaration and this is what it compiles to, only when
 * needed: a plain column with no null ordering stays a bare `orderBy('read_at', 'asc')`.
 */
final readonly class OrderExpression implements Expression
{
    private function __construct(private string $sql) {}

    /**
     * `coalesce(<wrapped>, <wrapped>, ...)` over a fallback chain: the row orders by the first
     * non-null value. COALESCE rather than IFNULL or ISNULL because it is the only one every
     * driver Laravel ships a grammar for implements.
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
     * `convert(<wrapped path> using <charset>) collate <collation>`: a JSON path ordered under a
     * named collation, for the drivers whose extracted JSON string carries a binary one (see the
     * table's sort applier). The extracted string is utf8mb4, so a utf8 collation applied to it
     * directly raises MySQL error 1253; converting to the connection's charset first makes the
     * pair valid. Both are held to a plain identifier, as a column is.
     */
    public static function collated(Grammar $grammar, string $column, string $charset, string $collation): self
    {
        foreach (['charset' => $charset, 'collation' => $collation] as $kind => $name) {
            if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
                throw new InvalidArgumentException(sprintf('The %s "%s" is not a plain identifier, so it cannot be composed into an order.', $kind, $name));
            }
        }

        return new self('convert('.$grammar->wrap(self::identifier($column)).' using '.$charset.') collate '.$collation);
    }

    /**
     * The null-ordering clause: `case when <value> is null then 0 else 1 end`, always ascending,
     * with the two literals swapped to move the nulls.
     *
     * One portable form on every driver. `NULLS FIRST` and `NULLS LAST` are native only on SQLite
     * 3.30+ and PostgreSQL 8.3+; MySQL, MariaDB and SQL Server have no such clause, and SQL Server
     * also refuses a bare `col IS NULL` in ORDER BY. CASE WHEN compiles everywhere, giving one SQL
     * shape, one assertion shape and no version probe, at the cost of an index PostgreSQL could
     * have used for a native null order. The row order is identical either way.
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

    #[\Override]
    public function getValue(Grammar $grammar): string
    {
        return $this->sql;
    }

    /**
     * The value being ordered by: one wrapped column, or a COALESCE over the chain. Shared so the
     * null-ordering clause tests the same value the order clause ranks.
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
     * Throws rather than sanitizing, as AggregateExpression does: an author-written column that is
     * not an identifier asks to order by something this vocabulary cannot express, and escaping it
     * would hide that. The arrow form is admitted, since a JSON path is a legitimate sort target:
     * the table has compiled `data.title` to `<table>.data->title` by now and the grammar's
     * wrapJsonSelector escapes it. The column and its optional table are held to the
     * plain-identifier shape, and each JSON key after an arrow to word characters, which may lead
     * with a digit since the grammar quotes a key.
     */
    private static function identifier(string $name): string
    {
        if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*\.)?[A-Za-z_][A-Za-z0-9_]*(->[A-Za-z0-9_]+)*$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'The column "%s" cannot be ordered by: a column named in a sort expression must be a plain identifier, optionally a JSON path. Order by it in your table\'s base query instead, where composing SQL is yours to do.',
                $name,
            ));
        }

        return $name;
    }
}
