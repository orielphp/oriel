<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

/**
 * The selection twin of `ForceDeleteAction` (ADR-0080). v5's
 * `Filament\Actions\ForceDeleteBulkAction`, ported.
 *
 * NO PER-RECORD VISIBILITY HERE, and the asymmetry with its row sibling is
 * structural rather than an omission. A bulk action lives in the TOOLBAR, so it
 * is drawn once for the whole table and there is no row for a per-record
 * predicate to vary against. v5 reaches the same conclusion from the other
 * direction: its bulk twins gate on the TRASHED FILTER's state instead
 * (`RestoreBulkAction.php:124-132` at v5.8.1 hides itself when the filter is
 * showing only live records), which needs no new mechanism here at all — an
 * Oriel author builds the schema per request and can read the filter's state
 * off that request in an ordinary `visible()`.
 *
 * The endpoint is the author's, as it is for every bulk action: the selection
 * envelope posts to a route the application owns (ADR-0019, ADR-0022), and
 * `Oriel\Oriel\Actions\BulkProcessingReport` is what turns its per-record
 * outcomes into the notification the reader sees.
 */
class ForceDeleteBulkAction extends BulkAction
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'forceDeleteBulk';

    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.force_delete_selected'))
            ->key(self::KEY)
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation();
    }
}
