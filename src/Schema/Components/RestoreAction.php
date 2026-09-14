<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Support\SoftDeleteState;

/**
 * Un-delete one trashed record (ADR-0080). v5's `Filament\Actions\RestoreAction`,
 * ported.
 *
 * A SUBCLASS rather than a factory, which is the opposite of the choice
 * `TrashedFilter` had to make, and the difference is not a preference: every
 * concrete filter is `final` so subclassing was unavailable there, while
 * `Action` is open (`BulkAction` already extends it), so the shape v5 uses is
 * available here and is the one an author porting a screen will reach for.
 *
 * THE DEFAULTS LAND IN `instantiate()` RATHER THAN IN `make()`, and the reason
 * is ordering. `Component::make()` runs `instantiate()` and then `configure()`,
 * which is where an application's `configureUsing()` callbacks fire (ADR-0013).
 * Setting the preset's defaults in an overridden `make()` would put them AFTER
 * those callbacks and silently beat them; setting them in `instantiate()` puts
 * them before, so a house style still wins. That is v5's own order, where
 * `setUp()` precedes configuration.
 *
 * WHAT THE AUTHOR STILL SUPPLIES: the endpoint. v5 performs the restore
 * in-process (`$record->restore()` inside a warm Livewire component); Oriel has
 * no warm component, so a restore is an ordinary write to a route the
 * application owns, exactly as ADR-0047's detach and dissociate are. So the
 * preset carries the label, the key, the colour, the confirmation and the
 * per-record visibility, and the author writes
 * `->action('/projects/{key}/restore')`.
 */
class RestoreAction extends Action
{
    /**
     * The key a row names when it hides this action (ADR-0080 D1a), matching
     * v5's `getDefaultName()` so the two vocabularies agree.
     */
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
            // Only a trashed record can be restored, which is v5's own
            // `visible()` predicate (`RestoreAction.php:60-66` at v5.8.1). Here
            // it rides the row rather than the node, because a row action is
            // serialized once for the whole table (ADR-0080 D1).
            ->visibleForRecord(static fn (mixed $record): bool => SoftDeleteState::isTrashed($record));
    }
}
