<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Support\SoftDeleteState;

/**
 * Delete one record (ADR-0080). v5's `Filament\Actions\DeleteAction`, ported.
 *
 * THIS ROW WAS FILED AS "naming and defaults rather than capability" AND THAT
 * IS FALSE, which reading v5 whole is what showed. `DeleteAction` carries
 * `hidden(fn (Model $record) => $record->trashed())` (`DeleteAction.php:43-49`
 * at v5.8.1): it takes itself away once the record is already in the trash,
 * because deleting a trashed record is either a no-op or a force delete and
 * neither is what the button says. That is a per-record predicate, which is a
 * capability Oriel did not have until ADR-0080 D1, not a default.
 *
 * It is the mirror of its two siblings: they appear only on a trashed record
 * and this one disappears there, so exactly one of the three shapes is offered
 * on any given row. Expressed through `hiddenForRecord()` rather than a negated
 * `visibleForRecord()` for the same reason v5 splits them — the preset should
 * say what it hides.
 *
 * Otherwise as `RestoreAction`: the defaults land in `instantiate()` so an
 * application's `configureUsing()` still wins, and the endpoint is the author's
 * to supply.
 */
class DeleteAction extends Action
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'delete';

    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.delete'))
            ->key(self::KEY)
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->hiddenForRecord(static fn (mixed $record): bool => SoftDeleteState::isTrashed($record));
    }
}
