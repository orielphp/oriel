<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;
use InvalidArgumentException;

/**
 * An author-supplied order as a bounded vocabulary rather than SQL. Four members, deliberately no
 * fifth: `column()`, a column with a direction, composing no SQL; `nullness()`, ordering by
 * whether a column is null and by nothing else ("unread first"); `nullsFirst()` and `nullsLast()`,
 * null placement within a value order, a different question from the one above; and `coalesce()`,
 * a fallback chain ("by due date, or by arrival if it has none").
 *
 * No raw SQL, no arbitrary function call, no CASE expression, and no closure handing you a
 * builder. v5 offers that escape hatch twice (`defaultSort()`'s closure form and
 * `sortable(query:)`); Oriel's escape hatch is your base query: order your own builder, declare no
 * sort, and the table leaves your ordering as written.
 *
 * Immutable and fluent by copy, so an expression can be shared, stored on a constant, or handed to
 * two tables.
 */
final readonly class SortExpression
{
    /**
     * @param  list<string>  $columns  the fallback chain, primary first; a single entry is a plain column reference
     * @param  'asc'|'desc'  $direction  narrowed to the two literals, so the direction Laravel's orderBy() receives is proven rather than re-checked at every call site
     * @param  bool|null  $nullsFirst  null when the author asked for no null ordering, so the driver's own default stands
     * @param  bool  $ranksNullnessOnly  whether the VALUE clause is suppressed, leaving only the null rank
     */
    private function __construct(
        public array $columns,
        public string $direction,
        public ?bool $nullsFirst,
        public bool $ranksNullnessOnly = false,
    ) {}

    /** Orders by one column, ascending until told otherwise. */
    public static function column(string $column): self
    {
        return new self([$column], 'asc', null);
    }

    /**
     * Orders by whether the column is null, and by nothing else. Nulls lead unless `nullsLast()`
     * says otherwise, since the missing rows (unread, unassigned, unreviewed) are what an author
     * reaches for this to surface.
     *
     * Unlike `column()->nullsFirst()`, which ranks nulls and then orders by the value, so a
     * secondary sort can only break ties, this emits the null rank alone, so whatever follows in
     * the composite order reaches every row:
     *
     *     ->defaultSort([SortExpression::nullness('read_at'), 'created_at' => 'desc'])
     *
     * is "unread first, newest throughout". A direction is refused here, because there are no
     * values to run in a direction: use nullsFirst() or nullsLast() to say which rank leads.
     */
    public static function nullness(string $column): self
    {
        return new self([$column], 'asc', true, true);
    }

    /**
     * Orders by the first non-null value across the chain. The primary column is what the table
     * treats the expression as being about: the wire's sort state, and what a reader's click is
     * compared against. Only the primary must be a declared column; a fallback is a value the
     * reader never sees as a column.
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
        return new self($this->columns, 'asc', $this->nullsFirst, $this->assertRanksValues('ascending'));
    }

    public function descending(): self
    {
        return new self($this->columns, 'desc', $this->nullsFirst, $this->assertRanksValues('descending'));
    }

    /** Puts the null rows before every valued row, whichever way the values run. */
    public function nullsFirst(): self
    {
        return new self($this->columns, $this->direction, true, $this->ranksNullnessOnly);
    }

    /** Puts the null rows after every valued row, whichever way the values run. */
    public function nullsLast(): self
    {
        return new self($this->columns, $this->direction, false, $this->ranksNullnessOnly);
    }

    /**
     * Refuses a direction on a nullness order: there are no values to run either way, so the call
     * would be a silent no-op.
     */
    private function assertRanksValues(string $called): bool
    {
        if ($this->ranksNullnessOnly) {
            throw new InvalidArgumentException(sprintf('A nullness order ranks null against not-null and orders by no value, so %s() has nothing to apply. Say which rank leads with nullsFirst() or nullsLast(), or order by the column itself with SortExpression::column().', $called));
        }

        return false;
    }

    /**
     * The column this expression is about: the wire's sort column, the identity a reader's click
     * is compared against, and the member the declared-column guard checks.
     */
    public function primaryColumn(): string
    {
        return $this->columns[0];
    }

    /**
     * Whether this is nothing more than "order by that column". Such an expression defers to the
     * column's own sortUsing() when it has one, so ordering by a column means one thing whether a
     * reader clicked it or a defaultSort() named it, as in v5. An expression with null ordering or
     * a chain is used verbatim.
     */
    public function isPlainColumnReference(): bool
    {
        return count($this->columns) === 1 && $this->nullsFirst === null && ! $this->ranksNullnessOnly;
    }

    /**
     * The ORDER BY clauses this expression becomes, in order. Null ordering is a separate leading
     * clause, since the portable form is a CASE ranking nullness before values compare, so one
     * expression can be two clauses.
     *
     * The caller supplies the qualified column names, because compiling a dot path needs the
     * table's query model, which this value object lacks.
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
                // Always ascending: the CASE literals carry the placement, so the value's own
                // direction below is the only one an author controls.
                'direction' => 'asc',
            ];
        }

        // A nullness order stops here: the rank is the order, and a value clause behind it would
        // leave nothing for a secondary sort to reach.
        if ($this->ranksNullnessOnly) {
            return $clauses;
        }

        $clauses[] = [
            // A single column stays a bare name, so the common order composes no SQL.
            'column' => count($qualified) === 1
                ? $qualified[0]
                : OrderExpression::fallbackChain($grammar, $qualified),
            'direction' => $this->direction,
        ];

        return $clauses;
    }
}
