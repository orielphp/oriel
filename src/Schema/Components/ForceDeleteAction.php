<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Support\SoftDeleteState;

/**
 * Permanently remove one already-trashed record (ADR-0080). v5's
 * `Filament\Actions\ForceDeleteAction`, ported.
 *
 * The shape and the reasoning are `RestoreAction`'s; read that class for why
 * these are subclasses, why the defaults land in `instantiate()`, and why the
 * endpoint stays the author's. The three differences from it are v5's own:
 * the colour is `danger` rather than `gray` (`ForceDeleteAction.php:32` at
 * v5.8.1), the verb is DELETE rather than PUT, and the record it acts on is
 * gone afterwards.
 *
 * It shares `RestoreAction`'s visibility predicate exactly, and that pairing is
 * deliberate in v5 too: a force delete is offered on precisely the records a
 * restore is, because both are things you can only do to something already in
 * the trash.
 */
class ForceDeleteAction extends Action
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'forceDelete';

    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.force_delete'))
            ->key(self::KEY)
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->visibleForRecord(static fn (mixed $record): bool => SoftDeleteState::isTrashed($record));
    }
}
