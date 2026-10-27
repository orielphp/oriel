<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\OrderExpression;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * A requested sort on a sortable() column wins; any other is ignored and the declared order
 * applies. The table owns the ordering whenever it states one: the active sort replaces the base
 * query's ORDER BY, so a clicked column is the sort rather than a tiebreaker behind a relation's
 * `->latest()`; a table with no order leaves it alone. v5 appends instead (a clicked sort then a
 * differing defaultSort()). Behind every order the qualified primary key is appended unless
 * already ordered, so pagination is stable; `defaultKeySort(false)` turns it off, as in v5. Every
 * order is a SortExpression, so null ordering and fallback chains share one applier.
 */
trait CanSortRecords
{
    /** Replaces the localized "Default order" in place (v5 falls back to a bare '-'). */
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
     * In priority order: the first is the primary (the wire's and the header's), the rest are
     * tiebreakers.
     *
     * @var list<SortExpression>
     */
    private array $defaultSortExpressions = [];

    /** Appends the primary key so a paginated order is total; true by default, as in v5. */
    private bool|Closure $hasDefaultKeySort = true;

    /**
     * The order when the request carries none, and the tiebreakers under one:
     *
     *     ->defaultSort('name')                                        // a column, ascending
     *     ->defaultSort('read_at', 'asc')                              // Filament's own shape
     *     ->defaultSort(['read_at' => 'asc', 'created_at' => 'desc'])   // a composite order
     *     ->defaultSort(SortExpression::column('read_at')->nullsFirst())
     *     ->defaultSort(['updated_at' => 'desc', 'id' => 'asc'])        // the key's own direction
     *
     * A map, since a column cannot be ordered twice; an expression carries its own column and
     * mixes with pairs: `->defaultSort([SortExpression::column('read_at')->nullsFirst(),
     * 'created_at' => 'desc'])`. Refused: a direction beside an array or expression, an empty
     * array, a bare string in the array, two members on one column.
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
     * v5's name, default and semantics: the qualified key follows every order so a page boundary
     * cannot reshuffle tying rows. Turn it off only for a model with no primary key
     * (`->defaultKeySort(false)`); a non-total order can then show a tying row on two pages or
     * none.
     */
    public function defaultKeySort(bool|Closure $condition = true): static
    {
        $this->hasDefaultKeySort = $condition;

        return $this;
    }

    /** A closure is evaluated per serialization, as in v5. */
    private function hasDefaultKeySort(): bool
    {
        return (bool) $this->evaluate($this->hasDefaultKeySort);
    }

    /**
     * A plain column at a direction, as a SortExpression, so there is one thing to resolve and
     * apply.
     */
    private static function columnExpression(string $column, string $direction): SortExpression
    {
        $expression = SortExpression::column($column);

        return $direction === 'desc' ? $expression->descending() : $expression;
    }

    /**
     * Two members on one column would emit a dead second ORDER BY clause.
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
     * A requested sort on a sortable() column, or null.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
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
     * Only a column and a direction: the clicked column or the declared primary. An expression's
     * shape never reaches the wire.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
     * @return array{column: string, direction: 'asc'|'desc'}|null
     */
    private function resolveSort(array $state): ?array
    {
        return $this->requestedSort($state) ?? $this->defaultSortState();
    }

    /**
     * No request consulted; also used by the request-blind records() source.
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
     * Primaries only: a chain's fallback is never shown as a column, so it need not be declared.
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
     * The resolved sort, then every declared expression it did not name, so a clicked header keeps
     * the declared tiebreakers ("unread first, newest throughout"). Empty means no order: the base
     * query keeps its own.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
     * @return list<SortExpression>
     */
    private function resolveOrder(array $state): array
    {
        $requested = $this->requestedSort($state);

        if ($requested !== null) {
            $primaryKey = $requested['column'];
            $order = $this->columnSortExpressions($primaryKey, $requested['direction']);
        } else {
            $primary = $this->defaultSortExpressions[0] ?? null;

            if ($primary === null) {
                return [];
            }

            $primaryKey = $primary->primaryColumn();
            $order = $this->resolveThroughColumn($primary);
        }

        foreach ($this->defaultSortExpressions as $expression) {
            if ($expression->primaryColumn() !== $primaryKey) {
                array_push($order, ...$this->resolveThroughColumn($expression));
            }
        }

        return $order;
    }

    /**
     * A plain column defers to its own sortUsing() or sortable() list, whether clicked or
     * declared; an expression with null ordering or a chain passes through.
     *
     * @return list<SortExpression>
     */
    private function resolveThroughColumn(SortExpression $expression): array
    {
        return $expression->isPlainColumnReference()
            ? $this->columnSortExpressions($expression->primaryColumn(), $expression->direction)
            : [$expression];
    }

    /**
     * The column's own sortUsing() when declared, its sortable() list when given, else a plain
     * reference. The list is applied in reverse, as v5's applySort() does, so the written last
     * entry leads.
     *
     * @param  'asc'|'desc'  $direction
     * @return list<SortExpression>
     */
    private function columnSortExpressions(string $key, string $direction): array
    {
        foreach ($this->flatColumns as $column) {
            if ($column->key !== $key) {
                continue;
            }

            if ($column->sortUsing !== null) {
                return [$column->resolveSortExpression($direction)];
            }

            if ($column->sortColumns !== null) {
                return array_map(
                    static fn (string $attribute): SortExpression => self::columnExpression($attribute, $direction),
                    array_reverse($column->sortColumns),
                );
            }
        }

        return [self::columnExpression($key, $direction)];
    }

    /**
     * `reorder()` drops the base query's ordering (a relation's `->latest()`, a scope's orderBy)
     * before the table states its own; a table with no order leaves the builder alone. One applier
     * beside search and filters, for plain and expression orders alike.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<SortExpression>  $order
     * @return Builder<covariant Model>
     */
    private function applyOrder(Builder $query, array $order): Builder
    {
        // The tiebreaker follows the primary's direction, ascending when there is none, as in v5.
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
                    $query->orderBy($this->collatedJsonPath($query, $clause['column']), $clause['direction']);
                }
            }
        }

        return $this->applyKeySort($query, $direction);
    }

    /**
     * MySQL and MariaDB compare an extracted JSON string under `utf8mb4_bin`, so a JSON path would
     * order case-sensitively where a text column orders under the connection's collation. The
     * path takes the connection's collation so the two agree; the other drivers compare both
     * alike already. The path is converted to the connection's charset first, because a utf8
     * collation on the utf8mb4 extract raises 1253. Without both keys configured, or with either
     * not a plain identifier, the path orders as the grammar writes it.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function collatedJsonPath(Builder $query, Expression|string $column): Expression|string
    {
        $connection = $query->getConnection();

        if ($column instanceof Expression || ! str_contains($column, '->') || ! $connection instanceof Connection) {
            return $column;
        }

        $charset = $connection->getConfig('charset');
        $collation = $connection->getConfig('collation');

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            || ! is_string($charset) || preg_match('/^[A-Za-z0-9_]+$/', $charset) !== 1
            || ! is_string($collation) || preg_match('/^[A-Za-z0-9_]+$/', $collation) !== 1) {
            return $column;
        }

        return OrderExpression::collated($query->getQuery()->getGrammar(), $column, $charset, $collation);
    }

    /**
     * Orders by a relation path, or reports none. The subquery goes to orderBy() as a builder
     * rather than through compile(): OrderExpression runs every column through identifier(), the
     * guard that keeps raw SQL off `?sort=`, and an Expression would drop the subquery's bindings
     * (a morph class). So a relation path takes the plain member and null ordering refuses it by
     * name (v5 has no null ordering at all).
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
     * Appended last. It runs even when the table states no order, as in v5: it reorders nothing,
     * only settles ties the base order leaves. Its direction follows the primary.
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
     * Both of v5's checks: the qualified name and the bare column, so `defaultSort('id')` on
     * `users.id` is not duplicated. An Expression clause is skipped: it is not a plain key
     * reference.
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
