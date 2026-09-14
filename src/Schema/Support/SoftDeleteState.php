<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Whether one record is trashed, answered for BOTH of a table's record shapes
 * (ADR-0080). It exists because the soft-delete presets ask the same question
 * from four places and a table's "record" is not one type: a `query()` table
 * hands its predicates an Eloquent `Model` and a `records()` table hands them a
 * plain array (ADR-0022 D2 keeps the two paths symmetric, and this is the same
 * symmetry one level down).
 *
 * The MODEL branch mirrors v5, which guards with `method_exists($record,
 * 'trashed')` before calling it (`RestoreAction.php:61-65` at v5.8.1) rather
 * than assuming the trait. A model without the trait is not trashed, which is
 * the reading that makes a soft-delete action simply never appear on a table
 * of ordinary models instead of fataling on one.
 *
 * The ARRAY branch reads the conventional `deleted_at` key, and that is a real
 * limitation worth stating rather than hiding: an array source has no model, so
 * there is nothing to ask for an overridden `DELETED_AT` name. A `records()`
 * table whose rows spell the column differently is not served here, and the
 * honest place to say so is the one place the assumption is made. The query
 * path, which is where soft deletes actually live, reads the column off the
 * model and is unaffected (see `TrashedFilter::deletedAtColumn()`).
 */
final class SoftDeleteState
{
    public const string ARRAY_KEY = 'deleted_at';

    public static function isTrashed(mixed $record): bool
    {
        if ($record instanceof Model) {
            return method_exists($record, 'trashed') && $record->trashed();
        }

        return is_array($record) && ($record[self::ARRAY_KEY] ?? null) !== null;
    }
}
