<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;

/**
 * v5's ViewAction: a read only modal over the record, with no submit and a Close control. Its
 * schema() is drawn as an infolist over the record (entries, as v5's schema() takes), which a row
 * fetches on the modal's mount pass, as a formless modal that mounts does. Without a schema, a
 * resource list points it at the view page, as v5's `getDefaultActionUrl()` does.
 */
class ViewAction extends Action
{
    /** The key a row names it by, and the first a default record action looks for, as in v5. */
    public const string KEY = 'view';

    #[\Override]
    protected static function instantiate(): static
    {
        return parent::instantiate()
            ->label(self::chrome('actions.view'))
            ->key(self::KEY)
            ->tableIcon('eye')
            ->groupedIcon('eye')
            ->color('gray');
    }

    /**
     * The entries the modal shows, read from the record: the row's in a table, the page's in a
     * record page's header.
     *
     * @param  array<Component>|Closure  $components
     */
    #[\Override]
    public function schema(array|Closure $components): static
    {
        if ($components instanceof Closure) {
            throw new InvalidArgumentException('ViewAction::schema() takes its entries as a list; a closure is not built for the view preset, whose entries are drawn inside an Infolist when the modal is declared.');
        }

        // The row's record reaches a formless modal on its mount pass, so the modal mounts.
        if (! $this->hasModalChrome('heading')) {
            $this->modalHeading(self::recordConfirmationHeading('resources.view_title', 'actions.view'));
        }

        return $this->modalContent([Infolist::make()->schema($components)])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(self::chrome('modals.close'))
            ->mountUsing(static function (Model $record): void {});
    }
}
