<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * v5's EditAction (`actions/src/EditAction.php`): "Edit", primary, with a `square-pen` icon on its table and grouped triggers. With schema()
 * its modal form is filled from the record and its closure updates the record on the page's call
 * route (ADR-0170), saying "Saved". On a resource list it opens the edit page when the resource
 * has one, as v5's `Resources\Pages\Page::getDefaultActionUrl()` does. `url()` or
 * `action('/url')` replaces either.
 */
class EditAction extends Action
{
    /** The key a row names it by, after `view`, as v5's default record action looks for it. */
    public const string KEY = 'edit';

    #[\Override]
    protected static function instantiate(): static
    {
        return parent::instantiate()
            ->label(self::chrome('resources.edit'))
            ->key(self::KEY)
            ->color('primary')
            ->tableIcon('square-pen')
            ->groupedIcon('square-pen')
            ->successNotificationTitle(self::chrome('resources.saved'));
    }

    /** Its modal form is filled from the record and updates it, unless the author says otherwise. */
    #[\Override]
    public function schema(array|Closure $components): static
    {
        parent::schema($components);

        if ($components === []) {
            return $this;
        }

        $this->modalHeading(self::recordConfirmationHeading('resources.edit_title', 'resources.edit'))
            ->modalSubmitActionLabel(self::chrome('resources.save_submit'));

        if (! $this->declaresPrefill()) {
            $this->fillForm(static fn (Model $record): array => $record->attributesToArray());
        }

        if (! $this->hasCallback() && ! $this->hasProp('action')) {
            $this->action(static function (Model $record, EditAction $action, array $data): void {
                $action->process(static fn (array $data, Model $record): bool => $record->update($data), ['data' => $data, 'record' => $record]);
                $action->success();
            });
        }

        return $this;
    }
}
