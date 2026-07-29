<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;
use InvalidArgumentException;

/**
 * An author-supplied order, stated as a bounded vocabulary rather than as SQL
 * (ADR-0045). Three members, and deliberately no fourth:
 *
 *  - a column reference with a direction, which is what defaultSort() already
 *    said and which composes no SQL at all;
 *  - null ordering, `nullsFirst()` or `nullsLast()`, which is what "unread
 *    first" actually needs and what ADR-0038 filed as unsayable;
 *  - a COALESCE fallback chain, for "by due date, or by when it arrived if it
 *    has none".
 *
 * WHAT IT REFUSES, and where to go instead. There is no raw SQL string, no
 * arbitrary function call, and no CASE expression in this vocabulary, and there
 * is no closure that hands you a builder to put one in. Filament v5 offers
 * exactly that escape hatch, twice (`defaultSort()`'s closure form and
 * `sortable(query:)`, both verified at v5.6.7), and Oriel deliberately offers
 * neither: THE ESCAPE HATCH IS YOUR BASE QUERY, where ADR-0038's composition
 * rules already govern. Order your own builder and declare no sort, and the
 * table leaves your ordering exactly as you wrote it.
 *
 * Immutable and fluent by copy, so an expression can be shared, stored on a
 * constant, or handed to two tables without either one changing it.
 */
final readonly class SortExpression
{
    /**
     * @param  list<string>  $columns  the fallback chain, primary first; a single entry is a plain column reference
     * @param  'asc'|'desc'  $direction  narrowed to the two literals, so the direction Laravel's orderBy() receives is proven rather than re-checked at every call site
     * @param  bool|null  $nullsFirst  null when the author asked for no null ordering, so the driver's own default stands
     */
    private function __construct(
        public array $columns,
        public string $direction,
        public ?bool $nullsFirst,
    ) {}

    /** Orders by one column, ascending until told otherwise. */
    public static function column(string $column): self
    {
        return new self([$column], 'asc', null);
    }

    /**
     * Orders by the first non-null value across the chain. The primary column
     * comes first and is the one the table treats this expression as being
     * ABOUT: it is what reaches the wire as the sort state, and what a reader's
     * click is compared against for the ADR-0038 drop rule.
     *
     * Only the primary has to be a declared column. A fallback is a value the
     * reader never sees as a column, so requiring one would mean declaring a
     * column purely to order by it.
     */
    public static function coalesce(string $column, string ...$fallbacks): self
    {
        if ($fallbacks === []) {
            throw new InvalidArgumentException(sprintf('A fallback chain needs something to fall back to, so coalesce("%s") needs at least one more column. Use SortExpression::column("%s") for a single one.', $column, $column));
        }

        return new self([$column, ...array_values($fallbacks)], 'asc', null);
    }

    public function ascending(): self
    {
        return new self($this->columns, 'asc', $this->nullsFirst);
    }

    public function descending(): self
    {
        return new self($this->columns, 'desc', $this->nullsFirst);
    }

    /** Puts the null rows before every valued row, whichever way the values run. */
    public function nullsFirst(): self
    {
        return new self($this->columns, $this->direction, true);
    }

    /** Puts the null rows after every valued row, whichever way the values run. */
    public function nullsLast(): self
    {
        return new self($this->columns, $this->direction, false);
    }

    /**
     * The column this expression is ABOUT: the wire's sort column, the drop-rule
     * identity, and the one member the declared-column guard checks.
     */
    public function primaryColumn(): string
    {
        return $this->columns[0];
    }

    /**
     * Whether this is nothing more than "order by that column". Such an
     * expression DEFERS to the column's own sortUsing() when it has one, so
     * ordering by a column means one thing whether a reader clicked it or a
     * defaultSort() named it, which is v5's behaviour (its default-sort string
     * path routes through the column's applySort too). An expression carrying
     * null ordering or a chain states the order literally and is used verbatim.
     */
    public function isPlainColumnReference(): bool
    {
        return count($this->columns) === 1 && $this->nullsFirst === null;
    }

    /**
     * The ORDER BY clauses this expression becomes, in the order they apply.
     * Null ordering is a separate leading clause because the portable form is a
     * CASE that ranks null-ness before the values are compared at all, so one
     * expression can be two clauses; everything else is one.
     *
     * The caller supplies the QUALIFIED column names, because compiling a dot
     * path to its arrow form needs the table's query model and this value object
     * has none (the same split ResolvesRecordPaths already draws).
     *
     * @param  list<string>  $qualified  this expression's columns, path-qualified, in the same order
     * @return list<array{column: Expression|string, direction: 'asc'|'desc'}>
     */
    public function compile(Grammar $grammar, array $qualified): array
    {
        if (count($qualified) !== count($this->columns)) {
            throw new InvalidArgumentException('A sort expression compiles against exactly its own columns, qualified in the same order.');
        }

        $clauses = [];

        if ($this->nullsFirst !== null) {
            $clauses[] = [
                'column' => OrderExpression::nullOrder($grammar, $qualified, $this->nullsFirst),
                // Always ascending: the CASE literals carry the placement, so the
                // clause direction stays fixed and the value's own direction below
                // is the only one an author controls.
                'direction' => 'asc',
            ];
        }

        $clauses[] = [
            // A single column stays a bare name, so the overwhelmingly common
            // order composes no SQL and reaches the grammar exactly as it did
            // before this vocabulary existed.
            'column' => count($qualified) === 1
                ? $qualified[0]
                : OrderExpression::fallbackChain($grammar, $qualified),
            'direction' => $this->direction,
        ];

        return $clauses;
    }
}
