<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Whether one record is trashed, for both of a table's record shapes: a `query()` table hands its
 * predicates an Eloquent `Model`, a `records()` table a plain array.
 *
 * The model branch mirrors v5, which guards with `method_exists($record, 'trashed')`: a model
 * without the trait is not trashed, so a soft-delete action never appears on a table of ordinary
 * models instead of fataling.
 *
 * The array branch reads the conventional `deleted_at` key, a stated limitation: an array source
 * has no model to ask for an overridden `DELETED_AT`, so a `records()` table spelling the column
 * differently is not served here. The query path reads the column off the model (see
 * `TrashedFilter::deletedAtColumn()`).
 */
final class SoftDeleteState
{
    public const string ARRAY_KEY = 'deleted_at';

    public static function usesSoftDeletes(Model|string $model): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($model), true);
    }

    /**
     * Callers have already checked the trait; `method_exists` is what lets the analyser see
     * `restore()`.
     */
    public static function restore(Model $record): bool
    {
        return method_exists($record, 'restore') && $record->restore() === true;
    }

    public static function isTrashed(mixed $record): bool
    {
        if ($record instanceof Model) {
            return method_exists($record, 'trashed') && $record->trashed();
        }

        return is_array($record) && ($record[self::ARRAY_KEY] ?? null) !== null;
    }
}
