<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;

/**
 * The five window selects that answer a record's neighbours in one statement, composed as named
 * expressions rather than `selectRaw()` strings. PHPStan requires a `literal-string` for
 * `selectRaw()` at level 9, which a composed string cannot be; behind a type the question becomes
 * whether this class can ever compose something unsafe, answered below.
 *
 * The window functions and the `over (order by ...)` frame are fixed literals, and the derived
 * column names are constants. The key column and every ordered column are held to a plain
 * identifier per dotted segment and wrapped by the connection's grammar. An order clause that is
 * already an `Expression` is asked for its own value through that grammar, the string the query
 * would run anyway.
 *
 * A raw order clause (`orderByRaw()` on an author's base query) is refused, so nothing emitted can
 * originate outside the identifier guard, and so is a column that is not a plain identifier. Both
 * refusals answer null, never an exception: the caller falls back to the ordered-key transfer,
 * slower but always correct.
 */
final readonly class NeighbourWindowExpression implements Expression
{
    private function __construct(private string $sql) {}

    /**
     * The five select fragments and the bindings they carry, or null when the
     * order contains something this class refuses to compose.
     *
     * @param  string  $qualifiedKey  the row key column, `table.column`
     * @param  list<array<string, mixed>>  $orders  the query's own resolved order clauses
     * @param  list<mixed>  $orderBindings  the query's `order` binding group
     * @param  array{key: string, position: string, total: string, previous: string, next: string}  $aliases
     * @return array{columns: list<self>, bindings: list<mixed>}|null
     */
    public static function over(Grammar $grammar, string $qualifiedKey, array $orders, array $orderBindings, array $aliases): ?array
    {
        $key = self::column($grammar, $qualifiedKey);

        if ($key === null || $orders === []) {
            return null;
        }

        $clauses = [];

        foreach ($orders as $order) {
            $clause = self::clause($grammar, $order);

            if ($clause === null) {
                return null;
            }

            $clauses[] = $clause;
        }

        $over = ' over (order by '.implode(', ', $clauses).')';

        return [
            'columns' => [
                new self($key.' as '.$grammar->wrap($aliases['key'])),
                new self('row_number()'.$over.' as '.$grammar->wrap($aliases['position'])),
                new self('count(*) over () as '.$grammar->wrap($aliases['total'])),
                new self('lag('.$key.')'.$over.' as '.$grammar->wrap($aliases['previous'])),
                new self('lead('.$key.')'.$over.' as '.$grammar->wrap($aliases['next'])),
            ],
            // The frame repeats in three of the five selects, so its bindings do too, in the order
            // those selects are added.
            'bindings' => [...$orderBindings, ...$orderBindings, ...$orderBindings],
        ];
    }

    #[\Override]
    public function getValue(Grammar $grammar): string
    {
        return $this->sql;
    }

    /**
     * One ordered clause as `<wrapped column or expression> asc|desc`, or null
     * when it cannot be composed.
     *
     * @param  array<string, mixed>  $order
     */
    private static function clause(Grammar $grammar, array $order): ?string
    {
        // A raw order is the one thing outside the identifier guard, so it is refused (see the
        // class docblock).
        if (($order['type'] ?? null) === 'Raw') {
            return null;
        }

        $declared = $order['direction'] ?? 'asc';
        $direction = is_string($declared) && strtolower($declared) === 'desc' ? 'desc' : 'asc';
        $column = $order['column'] ?? null;

        if ($column instanceof Expression) {
            return ((string) $grammar->getValue($column)).' '.$direction;
        }

        if (! is_string($column)) {
            return null;
        }

        $wrapped = self::column($grammar, $column);

        return $wrapped === null ? null : $wrapped.' '.$direction;
    }

    /** A possibly dotted column, each segment held to a plain identifier, then grammar-wrapped. */
    private static function column(Grammar $grammar, string $column): ?string
    {
        $segments = explode('.', $column);

        foreach ($segments as $segment) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $segment) !== 1) {
                return null;
            }
        }

        return implode('.', array_map(
            static fn (string $segment): string => (string) $grammar->wrap($segment),
            $segments,
        ));
    }
}
