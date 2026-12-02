<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Support\SoftDeleteState;

/**
 * A subclass rather than a factory (Action is open; filters are final). Defaults land in
 * instantiate() so an application's configureUsing() still wins, as v5's setUp() precedes
 * configuration. It runs its own work on the page's call route (ADR-0170), and `action()` replaces it.
 */
class RestoreAction extends Action
{
    /** The key a row names when it hides this action, as in v5. */
    public const string KEY = 'restore';

    #[\Override]
    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.restore'))
            ->key(self::KEY)
            ->tableIcon('undo-2')
            ->groupedIcon('undo-2')
            ->method('put')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(self::recordConfirmationHeading('actions.restore_title', 'actions.restore'))
            ->modalSubmitActionLabel(self::chrome('actions.restore'))
            ->recordWrite(static fn (Model $record): bool => method_exists($record, 'restore') && (bool) $record->restore(), 'actions.restored')
            ->modalIcon('undo-2')
            // Only a trashed record, asked per row and against a record page's own.
            ->visible(SoftDeleteState::isTrashed(...));
    }
}
