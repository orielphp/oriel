<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Illuminate\Database\Eloquent\Model;

/**
 * Reads one attribute off one record for display: the display half of the table's dot-path
 * resolution. `ResolvesRecordPaths` keeps the query half (compiling a path to the `->` form,
 * refusing a relation path a sort cannot back), a table concern with no meaning on a detail page,
 * where a relation path is legal.
 *
 * A flat key keeps the plain `getAttribute()` call; only a dotted key takes the `data_get` road.
 */
trait ResolvesDisplayState
{
    /** Whether a key addresses a path rather than a flat attribute. */
    protected function isPath(string $key): bool
    {
        return str_contains($key, '.');
    }

    /** The value for one key of one Eloquent record. */
    protected function resolveRecordState(Model $model, string $key): mixed
    {
        return $this->isPath($key)
            ? data_get($model, $key)
            : $model->getAttribute($key);
    }

    /**
     * The array-source twin: a `records()` row is a plain array, where `data_get` walks the same
     * path.
     *
     * @param  array<string, mixed>  $record
     */
    protected function resolveArrayState(array $record, string $key): mixed
    {
        return $this->isPath($key)
            ? data_get($record, $key)
            : $record[$key] ?? null;
    }

    /**
     * The source-agnostic form an Entry uses. A table knows its source and calls the specific
     * twin; an infolist gets whatever the author passed to Infolist::record(), a Model or a plain
     * array.
     */
    protected function resolveDisplayState(mixed $record, string $key): mixed
    {
        if ($record instanceof Model) {
            return $this->resolveRecordState($record, $key);
        }

        if (is_array($record)) {
            /** @var array<string, mixed> $record */
            return $this->resolveArrayState($record, $key);
        }

        // Neither: data_get walks a plain object or an ArrayAccess too, so a DTO record works
        // without a special case.
        return data_get($record, $key);
    }
}
