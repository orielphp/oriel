<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\LazyCollection;

/**
 * A row's `_key` when it is not the model key. With pivot duplicates allowed, one related model
 * appears twice, and a shared `_key` (the renderer's Vue key and selection identity) would tick
 * both rows; the pivot row's own key identifies it, as in v5. Oriel aliases pivot columns in both
 * modes, so `pivot.*` covers both. Three forms because three consumers need them: a display path,
 * a query column to pluck, and the alias lazyById() pages by. Only the relation manager calls it.
 */
trait HasRecordKey
{
    private ?string $recordKeyPath = null;

    private ?string $recordKeyColumn = null;

    private ?string $recordKeyAlias = null;

    public function recordKey(string $attributePath, string $queryColumn, ?string $queryAlias = null): static
    {
        $this->recordKeyPath = $attributePath;
        $this->recordKeyColumn = $queryColumn;
        $this->recordKeyAlias = $queryAlias;

        return $this;
    }

    /** Falls back to the model key. */
    private function resolveRowKey(Model $model): string
    {
        $key = $this->recordKeyPath === null
            ? $model->getKey()
            : $this->resolveRecordState($model, $this->recordKeyPath);

        return is_scalar($key) ? (string) $key : '';
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return list<string>
     */
    private function pluckRowKeys(Builder $query): array
    {
        // The alias first: pluck() keeps an existing select list, and a pivot query always has
        // one, so plucking `pivot_table.id` would read the related model's `id`.
        return array_values(
            $query
                ->pluck($this->recordKeyAlias ?? $this->recordKeyColumn ?? $query->getModel()->getKeyName())
                ->map(static fn (mixed $key): string => is_scalar($key) ? (string) $key : '')
                ->all(),
        );
    }

    /**
     * A declared row key constrains its own column; whereKey() stays the fallback.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $keys
     * @return Builder<covariant Model>
     */
    private function constrainToRowKeys(Builder $query, array $keys): Builder
    {
        if ($this->recordKeyColumn === null) {
            return $query->whereKey($keys);
        }

        return $query->whereIn($this->recordKeyColumn, $keys);
    }

    /**
     * The twin of constrainToRowKeys(): everything but these keys.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $keys
     * @return Builder<covariant Model>
     */
    private function excludeRowKeys(Builder $query, array $keys): Builder
    {
        if ($this->recordKeyColumn === null) {
            return $query->whereKeyNot($keys);
        }

        return $query->whereNotIn($this->recordKeyColumn, $keys);
    }

    public function getRecordKeyColumn(): ?string
    {
        return $this->recordKeyColumn;
    }

    /**
     * Pages by the row key: with duplicates the model key repeats and lazyById() drops rows. The
     * model key is qualified, since Laravel's cursor adds a bare `whereNotNull(id)` that is
     * ambiguous on a pivot join. A declared row key cannot be a cursor (its alias moves onto the
     * pivot relation after the query), so it pages by offset in the key's order, which its
     * uniqueness keeps stable.
     *
     * @param  Builder<covariant Model>  $query
     * @return LazyCollection<int, Model>
     */
    private function lazyByRowKey(Builder $query): LazyCollection
    {
        if ($this->recordKeyColumn === null) {
            $model = $query->getModel();

            return $query->lazyById(column: $model->getQualifiedKeyName(), alias: $model->getKeyName());
        }

        return $query->reorder($this->recordKeyColumn)->lazy();
    }
}
