<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\LazyCollection;

/**
 * The reserved `_key` of a row, when it is not the model's own key (ADR-0047 D4).
 *
 * A row's identity was `$model->getKey()` in five places: the row serializer,
 * both branches of `matchingKeys()`, and both branches of the selection
 * reconciler. That is correct for every table where one model is one row, which
 * was every table before this record.
 *
 * The pivot-duplicates regime breaks that assumption on purpose. When a
 * `BelongsToMany` relation manager allows duplicates, the same related model
 * legitimately appears twice, so the model key stops identifying a row: two rows
 * would share a `_key`, which the renderer uses BOTH as its Vue `:key` and as
 * the selection identity, so ticking one checkbox would tick the other. The row
 * is the PIVOT row, and the pivot row's own key is what identifies it.
 *
 * v5 reaches the same conclusion (`getTableRecordKey()` returns
 * `$record->getAttributeValue($pivotKeyName)` when duplicates are allowed) and
 * pays for it with a naming fork: it skips the pivot column aliasing in that
 * mode, so the pivot's `id` collides with the related model's `id` inside
 * `select "pivot_table".*, "related_table".*`. Oriel aliases in both modes, so
 * the key path here reads the hydrated pivot rather than a colliding attribute,
 * and one authoring convention (`pivot.*`) covers both modes.
 *
 * Three arguments rather than one because the three consumers need three forms
 * of the same identity: a display path for the serializer, a query column for
 * the pluck, and the alias that column carries in the select so `lazyById()` can
 * page by it. The relation manager is the only shipped caller.
 */
trait HasRecordKey
{
    /** The display path, resolved against the model with the shared dot-path resolver. */
    private ?string $recordKeyPath = null;

    /** The (optionally qualified) column the key plucks from. */
    private ?string $recordKeyColumn = null;

    /** The alias that column carries in the select, for lazyById's cursor. */
    private ?string $recordKeyAlias = null;

    public function recordKey(string $attributePath, string $queryColumn, ?string $queryAlias = null): static
    {
        $this->recordKeyPath = $attributePath;
        $this->recordKeyColumn = $queryColumn;
        $this->recordKeyAlias = $queryAlias;

        return $this;
    }

    /**
     * The row identity for one model. Falls back to the model key, which is
     * every table that never declared one.
     */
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
        // The ALIAS first, deliberately. `pluck()` only overrides the select list
        // when the query has none (`Query\Builder::onceWithColumns` returns
        // early otherwise), and a pivot query always has one, so plucking the
        // qualified `pivot_table.id` runs the full select and then reads `id`
        // off it, which is the RELATED model's key. The alias is a real column
        // in that select, so it reads the pivot's.
        return array_values(
            $query
                ->pluck($this->recordKeyAlias ?? $this->recordKeyColumn ?? $query->getModel()->getKeyName())
                ->map(static fn (mixed $key): string => is_scalar($key) ? (string) $key : '')
                ->all(),
        );
    }

    /**
     * Narrows a query to a set of ROW keys. `whereKey()` is the model-key form
     * and stays the fallback; a declared row key constrains its own column,
     * because a pivot key compared against the related model's key matches
     * either nothing or the wrong row.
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

    /** The declared row key column, or null when rows are keyed by the model. */
    public function getRecordKeyColumn(): ?string
    {
        return $this->recordKeyColumn;
    }

    /**
     * Chunked iteration that pages by the ROW key rather than the model key.
     * With duplicates allowed the model key repeats, and `lazyById()` over a
     * repeating cursor drops rows, so the pivot key (unique and monotonic) is
     * the order whenever one was declared.
     *
     * The model key is QUALIFIED, because Laravel's cursor adds a bare
     * `whereNotNull(id)` even to the first chunk and a query joining another
     * table with an `id` (every pivot query does) then fails as ambiguous; it is
     * read back off each model by its bare name. A declared row key cannot be a
     * cursor at all, because the relation manager moves its alias off each model
     * onto the pivot relation after the query runs, and `lazyById()` reads the
     * cursor from the model; it pages by offset in the key's own order instead,
     * which the key's uniqueness keeps stable (both found by the ADR-0098
     * review, and both predating it on the predicate paths).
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
