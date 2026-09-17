<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * The declared order plus the request resolution and the sortable whitelist
 * (ADR-0011 D3): a request sort naming a sortable() column wins, any other is
 * ignored and the declared order applies.
 *
 * ORDERING COMPOSITION (ADR-0038 O1, BREAKING). The table OWNS the ordering
 * whenever it has one to state: an active sort, whether clicked or declared,
 * REPLACES whatever ORDER BY the base query carried, so the clicked column is
 * the sort rather than a tiebreaker behind a relation's own `->latest()`. A
 * table that states no order at all leaves the base query's ordering untouched,
 * which is what keeps a pre-ordered relation a usable data source. This is a
 * deliberate divergence from Filament v5: v5's `applySortingToTableQuery()`
 * appends its `orderBy`, so a pre-ordered v5 table has the same dead header
 * Oriel used to have. Re-verified at v5.6.7 on 2026-07-29, and the record
 * corrected while re-verifying: v5 does not purely append. A clicked sort and a
 * DIFFERING `defaultSort()` compose there too, clicked first and the default
 * behind it, which is the same shape as O2's rule rather than the flat append
 * ADR-0038 described.
 *
 * THE KEY TIEBREAKER (ADR-0053 D3). Behind whatever order the above resolves, the
 * model's qualified primary key is appended unless something already orders it, so
 * a paginated order is total and a page boundary cannot reshuffle tying rows. It is
 * on by default and turned off with `defaultKeySort(false)`, both of which are v5's.
 * It appends even when the table states no order, which does not weaken O1: nothing
 * is reordered, so a pre-ordered relation still decides its own order and the key
 * only settles the rows that order leaves tying.
 *
 * EXPRESSION ORDERS (ADR-0045). Every order this trait resolves is a
 * SortExpression, including the plain column/direction pair, so null ordering
 * and fallback chains ride the ONE applier beside search and filters rather than
 * a parallel path. A plain pair compiles to exactly the SQL it always did.
 */
trait CanSortRecords
{
    /**
     * The columns-layout sort control's "no sort" option, ADR-0082. A
     * node-owned translatable default (ADR-0014), so an author's value replaces
     * the localized string in place and needs no wire key of its own.
     *
     * v5 spells it `defaultSortOptionLabel()` and falls back to a bare '-'
     * (`CanSortRecords::getDefaultSortOptionLabel()` at v5.8.2); Oriel's
     * fallback is the localized "Default order" it already shipped, which names
     * the option instead of drawing a dash a reader has to guess at.
     */
    private string|Closure|null $defaultSortOptionLabel = null;

    public function defaultSortOptionLabel(string|Closure|null $label): static
    {
        $this->defaultSortOptionLabel = $label;

        return $this;
    }

    private function resolvedDefaultSortOptionLabel(): ?string
    {
        $label = $this->evaluate($this->defaultSortOptionLabel);

        return is_string($label) && $label !== '' ? $label : null;
    }

    /**
     * The declared order, as one or more expressions in priority order. The
     * first is the primary (the one that reaches the wire and the header
     * affordance); the rest are tiebreakers.
     *
     * @var list<SortExpression>
     */
    private array $defaultSortExpressions = [];

    /**
     * Whether the model's primary key is appended behind the declared order, so a
     * paginated order is always total (ADR-0053 D3). Default TRUE, which is v5's.
     */
    private bool|Closure $hasDefaultKeySort = true;

    /**
     * The initial order used when the request carries no sort, and the
     * tiebreakers that hold under one (ADR-0038 O2). Four forms, one mechanism:
     *
     *     ->defaultSort('name')                                        // a column, ascending
     *     ->defaultSort('read_at', 'asc')                              // Filament's own shape
     *     ->defaultSort(['read_at' => 'asc', 'created_at' => 'desc'])   // a composite order
     *     ->defaultSort(SortExpression::column('read_at')->nullsFirst())
     *
     * A map rather than a list of pairs because a column cannot be ordered
     * twice, which the key enforces for free. A SortExpression carries its own
     * column, so it stands as a bare member of that array and mixes with pairs
     * (ADR-0045 O2), which is what lets the founding case read as one line:
     *
     *     ->defaultSort([SortExpression::column('read_at')->nullsFirst(), 'created_at' => 'desc'])
     *
     * Passing a direction beside an array or an expression is refused, an empty
     * array is refused, a bare string in the array is refused with a message
     * naming the map form, and two members ordering the same column are refused.
     * Every direction is validated at build time.
     *
     * @param  string|array<array-key, string|SortExpression>|SortExpression  $column  A column name, an expression, or an array of pairs and expressions. Typed by array-key rather than string because PHP casts a numeric-string key to an int, which is the list form the guard below refuses.
     */
    public function defaultSort(string|array|SortExpression $column, ?string $direction = null): static
    {
        if ($column instanceof SortExpression) {
            if ($direction !== null) {
                throw new InvalidArgumentException('A SortExpression carries its own direction, so the second argument cannot be passed beside it: state it with ascending() or descending().');
            }

            $this->defaultSortExpressions = [$column];

            return $this;
        }

        if (is_string($column)) {
            $this->defaultSortExpressions = [self::columnExpression($column, $this->normalizeSortDirection($direction ?? 'asc'))];

            return $this;
        }

        if ($direction !== null) {
            throw new InvalidArgumentException('A composite defaultSort() carries its own direction per column, so the second argument cannot be passed beside it.');
        }

        if ($column === []) {
            throw new InvalidArgumentException('A composite defaultSort() needs at least one column.');
        }

        $expressions = [];

        foreach ($column as $key => $member) {
            if (is_string($key)) {
                if ($member instanceof SortExpression) {
                    throw new InvalidArgumentException(sprintf('A SortExpression carries its own column, so it stands on its own in a composite defaultSort() rather than under the key "%s".', $key));
                }

                $expressions[] = self::columnExpression($key, $this->normalizeSortDirection($member));

                continue;
            }

            if (! $member instanceof SortExpression) {
                throw new InvalidArgumentException(sprintf('A composite defaultSort() is a map of column to direction, so "%s" needs to be a key: defaultSort([\'%s\' => \'asc\']). Only a SortExpression stands on its own, because it carries its own column.', $member, $member));
            }

            $expressions[] = $member;
        }

        $this->assertOrdersEachColumnOnce($expressions);

        $this->defaultSortExpressions = $expressions;

        return $this;
    }

    /**
     * The primary-key tiebreaker behind every order (ADR-0053 D3), following
     * Filament v5's name, its default, and its semantics (verified at v5.7.5,
     * `packages/tables/src/Table/Concerns/CanSortRecords.php` for the setter and
     * `packages/tables/src/Concerns/CanSortRecords.php::applySortingToTableQuery()`
     * for the application).
     *
     * Left alone, a table appends the model's qualified key to whatever order it
     * ends up with, so a page boundary cannot reshuffle rows that tie on the sort
     * column. Turn it off for a model with no primary key, which is v5's own
     * documented reason:
     *
     *     ->defaultKeySort(false)
     *
     * The hazard that comes with turning it off is worth stating where an author
     * reads it: an order that is not TOTAL can list a tying row on two pages or on
     * neither, because the database is free to return tying rows in any order and
     * a page is a window over that order.
     */
    public function defaultKeySort(bool|Closure $condition = true): static
    {
        $this->hasDefaultKeySort = $condition;

        return $this;
    }

    /**
     * Whether the tiebreaker applies, following v5's reader name. A Closure is
     * evaluated per serialization, exactly as v5 evaluates its own.
     */
    private function hasDefaultKeySort(): bool
    {
        return (bool) $this->evaluate($this->hasDefaultKeySort);
    }

    /**
     * A plain column reference at a stated direction: the shape every pre-ADR-0045
     * default sort had, expressed in the vocabulary so there is one thing to
     * resolve, apply, and test.
     */
    private static function columnExpression(string $column, string $direction): SortExpression
    {
        $expression = SortExpression::column($column);

        return $direction === 'desc' ? $expression->descending() : $expression;
    }

    /**
     * The property the map form got for free, kept once an expression can stand
     * beside a pair: two members ordering the same column would emit two ORDER BY
     * clauses over it, the second of which can never do anything.
     *
     * @param  list<SortExpression>  $expressions
     */
    private function assertOrdersEachColumnOnce(array $expressions): void
    {
        $seen = [];

        foreach ($expressions as $expression) {
            $column = $expression->primaryColumn();

            if (array_key_exists($column, $seen)) {
                throw new InvalidArgumentException(sprintf('A composite defaultSort() orders each column once, and "%s" is named twice.', $column));
            }

            $seen[$column] = true;
        }
    }

    /** @return 'asc'|'desc' */
    private function normalizeSortDirection(string $direction): string
    {
        $normalized = strtolower($direction);

        if (! in_array($normalized, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException(sprintf('The sort direction "%s" must be "asc" or "desc".', $direction));
        }

        return $normalized;
    }

    /**
     * The reader's own sort, whitelisted: a request sort naming a sortable()
     * column, or null. A request sort naming any other column is ignored, per
     * ADR-0011 D3.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     * @return array{column: string, direction: 'asc'|'desc'}|null
     */
    private function requestedSort(array $state): ?array
    {
        $param = $state['sort'] ?? null;

        if (! is_string($param) || $param === '') {
            return null;
        }

        $first = explode(',', $param)[0];
        $descending = str_starts_with($first, '-');
        $column = ltrim($first, '-');

        return $this->isSortableColumn($column)
            ? ['column' => $column, 'direction' => $descending ? 'desc' : 'asc']
            : null;
    }

    /**
     * THE WIRE'S sort state, and only ever a column and a direction. A reader's
     * click reports the column they clicked, and a declared order reports its
     * primary; an expression's shape never reaches the wire, because the client
     * draws a header affordance and has no use for how the SQL was composed
     * (ADR-0038 O2, unchanged by ADR-0045).
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     * @return array{column: string, direction: 'asc'|'desc'}|null
     */
    private function resolveSort(array $state): ?array
    {
        return $this->requestedSort($state) ?? $this->defaultSortState();
    }

    /**
     * The declared primary's wire state, with no request consulted. Its second
     * caller is the request-blind records() source (ADR-0011 D2), which resolves
     * no request sort at all and still reports the declared order.
     *
     * @return array{column: string, direction: 'asc'|'desc'}|null
     */
    private function defaultSortState(): ?array
    {
        $primary = $this->defaultSortExpressions[0] ?? null;

        return $primary === null
            ? null
            : ['column' => $primary->primaryColumn(), 'direction' => $primary->direction];
    }

    /**
     * Every column the declared order names, for the construction guard that each
     * is a declared column. Primaries only: a fallback in a chain is a value the
     * reader never sees as a column, so requiring it declared would mean
     * declaring a column purely to order by it (ADR-0045).
     *
     * @return list<string>
     */
    private function declaredSortColumns(): array
    {
        return array_map(
            static fn (SortExpression $expression): string => $expression->primaryColumn(),
            $this->defaultSortExpressions,
        );
    }

    /**
     * The effective order, primary first: the resolved sort, then every declared
     * expression the sort did not already name (ADR-0038 O2). A clicked column
     * takes the primary slot and the declared expressions stay as tiebreakers
     * behind it, which is why "unread first, newest throughout" survives a reader
     * clicking a header. An empty list means the table states no order and the
     * base query keeps its own.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     * @return list<SortExpression>
     */
    private function resolveOrder(array $state): array
    {
        $requested = $this->requestedSort($state);

        if ($requested !== null) {
            $primary = $this->columnSortExpression($requested['column'], $requested['direction']);
        } else {
            $primary = $this->defaultSortExpressions[0] ?? null;

            if ($primary === null) {
                return [];
            }

            $primary = $this->resolveThroughColumn($primary);
        }

        $order = [$primary];

        foreach ($this->defaultSortExpressions as $expression) {
            if ($expression->primaryColumn() !== $primary->primaryColumn()) {
                $order[] = $this->resolveThroughColumn($expression);
            }
        }

        return $order;
    }

    /**
     * A plain column reference defers to that column's own sortUsing(), so
     * ordering by a column means the same thing whether a reader clicked it or a
     * defaultSort() named it. An expression carrying null ordering or a chain
     * states the order literally and passes through untouched.
     */
    private function resolveThroughColumn(SortExpression $expression): SortExpression
    {
        return $expression->isPlainColumnReference()
            ? $this->columnSortExpression($expression->primaryColumn(), $expression->direction)
            : $expression;
    }

    /**
     * What ordering by this column means, at this direction: the column's own
     * sortUsing() when it declares one (ADR-0045), and a plain reference
     * otherwise.
     *
     * @param  'asc'|'desc'  $direction
     */
    private function columnSortExpression(string $key, string $direction): SortExpression
    {
        foreach ($this->flatColumns as $column) {
            if ($column->key === $key && $column->sortUsing !== null) {
                return $column->resolveSortExpression($direction);
            }
        }

        return self::columnExpression($key, $direction);
    }

    /**
     * Applies the resolved order (ADR-0038 O1). `reorder()` drops whatever the
     * base query carried, including a relation's `->latest()` and a scope's own
     * `orderBy`, before the table states its own; a table with nothing to state
     * does not touch the builder at all, so an author who wants the base ordering
     * keeps it by declaring no sort. The (mutated) builder is returned so this
     * stays one applier beside search and filters, per ADR-0022 D2.
     *
     * ONE SEAM, PARAMETERIZED (ADR-0045). An expression order composes here
     * exactly as a plain one does: the same reorder, the same loop, and clauses
     * from the same compile() call, so there is no second path for a null order
     * or a chain to drift down.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<SortExpression>  $order
     * @return Builder<covariant Model>
     */
    private function applyOrder(Builder $query, array $order): Builder
    {
        // The tiebreaker follows the active primary's direction, and a table that
        // states no order has no primary, so it falls back to ascending exactly as
        // v5's does when nothing is sorted.
        $direction = 'asc';

        if ($order !== []) {
            $direction = $order[0]->direction;

            $query->reorder();

            $grammar = $query->getQuery()->getGrammar();

            foreach ($order as $expression) {
                if ($this->applyRelationOrder($query, $expression)) {
                    continue;
                }

                $qualified = array_map(
                    $this->qualifyPathForQuery(...),
                    $expression->columns,
                );

                foreach ($expression->compile($grammar, $qualified) as $clause) {
                    $query->orderBy($clause['column'], $clause['direction']);
                }
            }
        }

        return $this->applyKeySort($query, $direction);
    }

    /**
     * Orders by a RELATION path, or reports that this expression names none
     * (ADR-0055 D1).
     *
     * The subquery goes to `orderBy()` as a BUILDER, not through
     * `SortExpression::compile()`, and the reason is the seam's own guard rather
     * than convenience. `OrderExpression` composes a portable CASE by running
     * every column through `identifier()`, which refuses anything that is not a
     * plain identifier or a JSON path — that guard is what makes ADR-0045's "no
     * raw SQL on a surface reachable from `?sort=`" a property instead of a
     * convention, and a subquery cannot pass it without weakening it. Worse, a
     * subquery carries BINDINGS (a morph constraint's class string) and an
     * `Expression` has nowhere to put them, so composing one into a CASE string
     * would lose them silently.
     *
     * So a relation path rides the PLAIN member and the null-ordering members
     * refuse it, loudly and by name. That limit is bounded and honest, and it is
     * still strictly more than v5 offers, which has no null-ordering vocabulary
     * at all. Lifting it means teaching the subquery to select the CASE rather
     * than teaching the CASE to hold a subquery, and that is a second consumer's
     * job under the ADR-0045 rule that keeps these seams closed.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function applyRelationOrder(Builder $query, SortExpression $expression): bool
    {
        $path = $this->relationPathFor($expression->primaryColumn(), forOrder: true);

        if ($path === null) {
            return false;
        }

        if (! $expression->isPlainColumnReference()) {
            throw new InvalidArgumentException(sprintf('The order over [%s] reaches a relation, so it can only be a plain column reference: null ordering and fallback chains compile a CASE expression that a correlated subquery cannot travel inside. Order by a column on this table instead, or state the order on your own base query.', $expression->primaryColumn()));
        }

        $query->orderBy($path->orderSubquery($query), $expression->direction);

        return true;
    }

    /**
     * The primary-key tiebreaker (ADR-0053 D3), appended LAST so it breaks ties and
     * decides nothing else.
     *
     * IT RUNS EVEN WHEN THE TABLE STATES NO ORDER, which is v5's semantics and
     * leaves ADR-0038 O1 intact rather than contradicting it: O1 promises that a
     * table with nothing to state does not REORDER the base query, and this does
     * not reorder anything. A relation's own `->latest()` still decides the order;
     * the key only settles the rows it leaves tying. The `reorder()` above is the
     * only thing that discards a base ordering, and it is still reached only by a
     * table that has an order of its own.
     *
     * The DIRECTION follows the active primary, as v5's does, so a descending sort
     * gets a descending tiebreaker and the two page boundaries agree.
     *
     * @param  Builder<covariant Model>  $query
     * @param  'asc'|'desc'  $direction
     * @return Builder<covariant Model>
     */
    private function applyKeySort(Builder $query, string $direction): Builder
    {
        if (! $this->hasDefaultKeySort()) {
            return $query;
        }

        $qualifiedKeyName = $query->getModel()->getQualifiedKeyName();

        if ($this->ordersKeyAlready($query, $qualifiedKeyName)) {
            return $query;
        }

        return $query->orderBy($qualifiedKeyName, $direction);
    }

    /**
     * Whether the order already reaches the key column, in which case appending it
     * again would emit a clause that can never do anything. Both of v5's checks are
     * ported: the qualified name, and the bare column name behind the last dot, so
     * a `defaultSort('id')` on a table whose model qualifies to `users.id` is
     * recognised as the same order rather than duplicated.
     *
     * An order clause carrying an Expression rather than a string (which is what
     * ADR-0045's null ordering and fallback chains compile to) is skipped rather
     * than stringified: it is not a plain column reference, so it cannot BE the key
     * order, and a raw clause that happens to mention the key is the author's own
     * total order to state.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function ordersKeyAlready(Builder $query, string $qualifiedKeyName): bool
    {
        foreach ($query->getQuery()->orders ?? [] as $order) {
            $column = $order['column'] ?? null;

            if (! is_string($column)) {
                continue;
            }

            if ($column === $qualifiedKeyName) {
                return true;
            }

            if (Str::afterLast($column, '.') === Str::afterLast($qualifiedKeyName, '.')) {
                return true;
            }
        }

        return false;
    }

    private function isSortableColumn(string $key): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column->key === $key && $column->sortable) {
                return true;
            }
        }

        return false;
    }
}
