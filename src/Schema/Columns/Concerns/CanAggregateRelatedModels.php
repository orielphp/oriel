<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Concerns;

use Closure;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Relationship aggregate columns (ADR-0084), the Filament v5 concern name and
 * the v5 signatures: counts(), exists(), avg(), max(), min() and sum() on a
 * column (`support/src/Concerns/CanAggregateRelatedModels.php:51-110`, v5.8.2
 * `7f52d19`).
 *
 * THE AGGREGATE IS PLAIN ELOQUENT AND SO IS THE PORT. v5's applier is six
 * `->when()` branches over `withAvg`/`withCount`/`withExists`/`withMax`/
 * `withMin`/`withSum` (`tables/src/Columns/Concerns/InteractsWithTableQuery.php:
 * 18-39`), and the RESULT reaches the cell by Laravel's own attribute naming
 * convention rather than by anything the framework adds: v5's own documentation
 * states the contract as "the name of the column must be `users_count`"
 * (`tables/docs/02-columns/01-overview.md:120`). Oriel's display resolver
 * already reads a flat key straight off the model, so nothing downstream of the
 * builder needs to know an aggregate happened — measured rather than assumed,
 * including the ADR-0034 footer, which aggregates over `fromSub($query
 * ->toBase(), 'oriel_summary')` and therefore sees the alias for free.
 *
 * ONE GUARD v5 DOES NOT HAVE, on the parity-is-the-floor doctrine. Because the
 * convention IS the contract, `TextColumn::make('mission_count')->counts(
 * 'missions')` renders an empty cell forever in v5, silently, and the author's
 * only clue is the absence. The setter therefore refuses a key that cannot
 * receive the aggregate and names the key Laravel will actually write. The
 * guard stands down where the answer is genuinely unknowable before the query
 * runs: a Closure specification, or an Expression aggregate column.
 *
 * TWO v5 HOLES ARE INHERITED RATHER THAN GUARDED, both because they already
 * fail loudly. A relationship that does not exist reaches Eloquent and throws;
 * `searchable()` over an aggregate emits `where <alias> like ?`, which no
 * supported driver accepts. Neither is the silent failure the guard above
 * exists for, so neither earns a second guard.
 */
trait CanAggregateRelatedModels
{
    /**
     * One entry per declared aggregate, in declaration order.
     *
     * @var list<array{method: string, relationships: string|array<mixed>|Closure|null, column: string|Expression|Closure|null}>
     */
    private array $relationshipAggregates = [];

    /**
     * @param  string|array<mixed>|Closure|null  $relationships
     */
    public function counts(string|array|Closure|null $relationships): static
    {
        return $this->aggregate('withCount', $relationships, '*', 'count');
    }

    /**
     * @param  string|array<mixed>|Closure|null  $relationships
     */
    public function exists(string|array|Closure|null $relationships): static
    {
        return $this->aggregate('withExists', $relationships, '*', 'exists');
    }

    /**
     * @param  string|array<mixed>|Closure|null  $relationship
     */
    public function avg(string|array|Closure|null $relationship, string|Expression|Closure|null $column): static
    {
        return $this->aggregate('withAvg', $relationship, $column, 'avg');
    }

    /**
     * @param  string|array<mixed>|Closure|null  $relationship
     */
    public function max(string|array|Closure|null $relationship, string|Expression|Closure|null $column): static
    {
        return $this->aggregate('withMax', $relationship, $column, 'max');
    }

    /**
     * @param  string|array<mixed>|Closure|null  $relationship
     */
    public function min(string|array|Closure|null $relationship, string|Expression|Closure|null $column): static
    {
        return $this->aggregate('withMin', $relationship, $column, 'min');
    }

    /**
     * @param  string|array<mixed>|Closure|null  $relationship
     */
    public function sum(string|array|Closure|null $relationship, string|Expression|Closure|null $column): static
    {
        return $this->aggregate('withSum', $relationship, $column, 'sum');
    }

    public function hasRelationshipAggregates(): bool
    {
        return $this->relationshipAggregates !== [];
    }

    /**
     * Fold this column's aggregates into the table's one builder. v5's shape,
     * without its `->when()` chain: an unset aggregate is simply not recorded.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public function applyRelationshipAggregates(Builder $query): Builder
    {
        foreach ($this->relationshipAggregates as $aggregate) {
            $relationships = $this->evaluate($aggregate['relationships']);

            if (blank($relationships)) {
                continue;
            }

            $column = $this->evaluate($aggregate['column']);

            $query = $aggregate['method'] === 'withCount' || $aggregate['method'] === 'withExists'
                ? $query->{$aggregate['method']}($relationships)
                : $query->{$aggregate['method']}($relationships, $column);
        }

        return $query;
    }

    /**
     * @param  string|array<mixed>|Closure|null  $relationships
     */
    private function aggregate(
        string $method,
        string|array|Closure|null $relationships,
        string|Expression|Closure|null $column,
        string $function,
    ): static {
        $this->guardKeyReceivesAggregate($relationships, $column, $function);

        $this->relationshipAggregates[] = [
            'method' => $method,
            'relationships' => $relationships,
            'column' => $column,
        ];

        return $this;
    }

    /**
     * Refuse a column key no aggregate will ever write to.
     *
     * @param  string|array<mixed>|Closure|null  $relationships
     */
    private function guardKeyReceivesAggregate(
        string|array|Closure|null $relationships,
        string|Expression|Closure|null $column,
        string $function,
    ): void {
        if ($relationships instanceof Closure || $column instanceof Closure || $column instanceof Expression) {
            return;
        }

        $aliases = array_map(
            fn (string $name): string => $this->aliasFor($name, $function, $column ?? '*'),
            $this->relationshipNames($relationships),
        );

        if ($aliases === [] || in_array($this->key, $aliases, true)) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            'Column "%s" declares %s() but Laravel writes the result to "%s". Name the column after the aggregate, or alias the relationship.',
            $this->key,
            $function === 'count' ? 'counts' : $function,
            $aliases[0],
        ));
    }

    /**
     * The relationship names a specification resolves to: a bare string, a list
     * of names, or the KEYS of the scoping-closure form v5 documents.
     *
     * @param  string|array<mixed>|null  $relationships
     * @return list<string>
     */
    private function relationshipNames(string|array|null $relationships): array
    {
        if (is_string($relationships)) {
            return [$relationships];
        }

        if (! is_array($relationships)) {
            return [];
        }

        $names = [];

        foreach ($relationships as $key => $value) {
            $name = is_string($key) ? $key : $value;

            if (is_string($name)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Laravel's own alias rule, reproduced rather than approximated
     * (`Eloquent\Concerns\QueriesRelationships::withAggregate()`), including its
     * `relation as alias` form. The three lines are a duplication on purpose:
     * the convention is this feature's entire contract, so a guard that guessed
     * at it would be worse than none.
     */
    private function aliasFor(string $name, string $function, string $column): string
    {
        $segments = explode(' ', $name);

        if (count($segments) === 3 && Str::lower($segments[1]) === 'as') {
            return $segments[2];
        }

        return Str::snake(preg_replace(
            '/[^[:alnum:][:space:]_]/u',
            '',
            sprintf('%s %s %s', $name, $function, strtolower($column)),
        ) ?? '');
    }
}
