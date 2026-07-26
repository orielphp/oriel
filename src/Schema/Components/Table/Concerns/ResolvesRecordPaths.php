<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Dot-path column keys (ADR-0035 amendment, DB2).
 *
 * A column key was a flat attribute name and nothing else: the serializer read
 * `$model->getAttribute($key)`, the sort applied `orderBy($key)`, and the search
 * applied `orWhere($key, 'like', ...)`. That is enough for a table over columns
 * and useless for a table over a JSON payload, which is what Laravel's
 * `notifications` table is: everything worth showing lives inside `data`.
 *
 * A key may now hold a path. One authored key, two resolutions, each in the form
 * its consumer needs:
 *
 *  - DISPLAY walks the path with `data_get`, so it reaches into a cast array and
 *    into a loaded relation alike.
 *  - QUERY compiles the path to the `->` arrow form Laravel's grammar
 *    understands, so `data.title` becomes `data->title` and both SQLite and
 *    MySQL route it through `json_extract`. Verified in the grammars rather than
 *    assumed: `Grammar::isJsonSelector()` fires on any column string containing
 *    `->`, and `orderBy` compiles through the same `wrap()` as `where`, so the
 *    two cannot diverge.
 *
 * Query resolution is only defined when the path's HEAD is a JSON-cast attribute
 * on the query model. A relation path (`owner.name`) displays perfectly well and
 * has no SQL translation without a join, so marking one sortable or searchable
 * is refused rather than silently compiled into `"owner"."name"`, which is what
 * the un-pathed code did and why it produced a SQL error instead of an answer.
 *
 * Summarizers over a path are refused too, and that guard already existed:
 * `AggregateExpression::identifier()` throws on any key that is not a plain
 * identifier, having anticipated "a dotted relation path" by name. Aggregating a
 * JSON-extracted value is a different problem with a different answer per driver
 * (SQLite's `json_extract` returns the raw value where MySQL's is wrapped in
 * `json_unquote`), so it stays refused rather than guessed at.
 */
trait ResolvesRecordPaths
{
    /**
     * The cast types whose stored value is JSON, and therefore the only heads a
     * path can be compiled through. A custom cast class (`AsArrayObject`,
     * `AsCollection`, an application's own `Castable`) is deliberately NOT
     * recognised: `Model::hasCast()` compares against the cast's class string
     * for those, so accepting them would mean maintaining a list of everything
     * that happens to serialize as JSON. Such a column stays display-only, which
     * is the safe half.
     */
    private const array JSON_CAST_TYPES = ['array', 'json', 'object', 'collection'];

    /** Whether a column key addresses a path rather than a flat attribute. */
    private function isPath(string $key): bool
    {
        return str_contains($key, '.');
    }

    /**
     * The cell value for one column of one record. A flat key keeps the exact
     * `getAttribute()` call it always had, so every column that has ever shipped
     * serializes byte-identically; only a dotted key takes the new road.
     */
    private function resolveRecordState(Model $model, string $key): mixed
    {
        return $this->isPath($key)
            ? data_get($model, $key)
            : $model->getAttribute($key);
    }

    /**
     * The array-source twin. `records()` rows are plain arrays, where `data_get`
     * is the same walk over a different shape.
     *
     * @param  array<string, mixed>  $record
     */
    private function resolveArrayState(array $record, string $key): mixed
    {
        return $this->isPath($key)
            ? data_get($record, $key)
            : $record[$key] ?? null;
    }

    /**
     * The column name to hand a query builder: unchanged for a flat key, and the
     * arrow form for a path. Throws rather than compiling a path the model
     * cannot back, so the failure names the cause instead of arriving later as a
     * driver error about a column that does not exist.
     */
    private function qualifyPathForQuery(string $key): string
    {
        if (! $this->isPath($key)) {
            return $key;
        }

        $this->assertPathIsQueryable($key);

        return str_replace('.', '->', $key);
    }

    /**
     * Fails a dot-path column that asks for more than display. Called on the
     * render path so a misconfigured table fails on its first request rather
     * than on the first reader who clicks a sort header.
     */
    private function assertPathColumnsAreQueryable(): void
    {
        foreach ($this->flatColumns as $column) {
            if (! $this->isPath($column->key)) {
                continue;
            }

            if ($column->sortable || $column->searchable) {
                $this->assertPathIsQueryable($column->key);
            }
        }
    }

    /**
     * The one rule: a path is queryable when its head is a JSON-cast attribute
     * on the query model.
     */
    private function assertPathIsQueryable(string $key): void
    {
        $model = $this->query?->getModel();

        if ($model === null) {
            return;
        }

        $head = strtok($key, '.');

        if (is_string($head) && $model->hasCast($head, self::JSON_CAST_TYPES)) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            'The column [%s] is a path over [%s], which %s does not cast as JSON, so it can be displayed but not sorted or searched. Sort or search a real column instead.',
            $key,
            (string) $head,
            $model::class,
        ));
    }
}
