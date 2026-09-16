<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;

/**
 * The five window selects that answer a record's neighbours in one statement
 * (ADR-0075, amended 2026-09-16), composed as NAMED expressions rather than as
 * `selectRaw()` strings.
 *
 * It is a named type for the reasons `AggregateExpression` is one, and the
 * second of those reasons is what produced this class rather than a shorter
 * fix. `selectRaw($composed)` reads identically whether the string came from a
 * class constant or from a request, and PHPStan says so at level 9 by requiring
 * a `literal-string` — which the first draft of this fix was not, and which
 * cannot be made true by casting or by a docblock. Putting the composition
 * behind a type moves the question from "is this call safe" to "can this class
 * ever compose something unsafe", which is answerable and is answered below.
 *
 * WHAT IS TRUSTED AND WHY, the same audit `AggregateExpression` carries. The
 * window functions and the `over (order by ...)` frame are fixed literals. The
 * derived column names are class constants. The key column and every ordered
 * column are held to a plain identifier per dotted segment and then wrapped by
 * the connection's own grammar. An order clause that is already an `Expression`
 * is asked for its own value through that same grammar, which is the string the
 * query was going to execute anyway — composing it into a window adds no
 * authority it did not already have.
 *
 * AND WHAT IS REFUSED, which is how the audit above stays true. A RAW order
 * clause (`orderByRaw()` on an author's own base query) is refused rather than
 * carried, so no fragment this class emits can originate outside the identifier
 * guard. A column that is not a plain identifier is refused too. Both refusals
 * answer `null`, never an exception: the caller's fallback is the ordered-key
 * transfer, which is slower and always correct, so there is nothing here worth
 * failing a reader's page over.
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
            // The frame repeats in three of the five selects, so its bindings do
            // too, in the order those selects are added.
            'bindings' => [...$orderBindings, ...$orderBindings, ...$orderBindings],
        ];
    }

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
        // A raw order is the one thing outside the identifier guard, so it is
        // refused rather than carried. See the class docblock.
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
