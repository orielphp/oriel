<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Illuminate\Database\Eloquent\Model;

/**
 * Reading one attribute off one record for DISPLAY (ADR-0035 amendment DB2,
 * extracted by ADR-0036 E1).
 *
 * This is the display half of the table's dot-path resolution, and only the
 * display half. `ResolvesRecordPaths` keeps the query half (compiling a path to
 * the `->` arrow form, and refusing a relation path a sort cannot back),
 * because that is a table concern with no meaning on a detail page: an entry
 * never sorts, never searches, and never aggregates, so a relation path is
 * simply legal there.
 *
 * A flat key keeps the exact `getAttribute()` call it always had, so every
 * column that has ever shipped serializes byte-identically; only a dotted key
 * takes the `data_get` road.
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
     * The array-source twin. A `records()` row is a plain array, where
     * `data_get` is the same walk over a different shape.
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
     * The source-agnostic form an Entry uses. A table knows which source it has
     * and calls the specific twin; an infolist is handed whatever the author
     * passed to Infolist::record(), which may be a Model or a plain array.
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

        // An object that is neither: data_get walks a plain object or an
        // ArrayAccess just as well, so a DTO record works without a special
        // case for it.
        return data_get($record, $key);
    }
}
