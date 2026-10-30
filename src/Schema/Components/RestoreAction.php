<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Support\SoftDeleteState;

/**
 * A subclass rather than a factory (Action is open; filters are final). Defaults land in
 * instantiate() so an application's configureUsing() still wins, as v5's setUp() precedes
 * configuration. The author supplies the endpoint: `->action('/projects/{key}/restore')`.
 */
class RestoreAction extends Action
{
    /** The key a row names when it hides this action, as in v5. */
    public const string KEY = 'restore';

    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.restore'))
            ->key(self::KEY)
            ->method('put')
            ->color('gray')
            ->requiresConfirmation()
            // Only a trashed record, asked per row and against a record page's own.
            ->visible(static fn (mixed $record): bool => SoftDeleteState::isTrashed($record));
    }
}
