<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;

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

    private ?Closure $mutateRecordDataUsing = null;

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
        // As v5's getDefaultActionSchemaResolver(): fields are the form, drawn disabled.
        if (is_array($components) && self::declaresFields($components)) {
            return $this->fieldsSchema($components);
        }

        // The row's record reaches a formless modal on its mount pass, so the modal mounts.
        if (! $this->hasModalChrome('heading')) {
            $this->modalHeading(self::recordConfirmationHeading('resources.view_title', 'actions.view'));
        }

        return $this->modalContent([Infolist::make()->schema($components)])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(self::chrome('modals.close'))
            ->mountUsing(static function (Model|array $record): void {});
    }

    /**
     * v5's `mutateRecordDataUsing()`: reshapes the record's attributes before they fill the form.
     * An infolist reads the record itself, so it is not reshaped, and only the form a schema()
     * of fields draws is filled from this.
     */
    public function mutateRecordDataUsing(?Closure $callback): static
    {
        $this->mutateRecordDataUsing = $callback;

        return $this;
    }

    /**
     * @return array<string, mixed>
     *
     * @internal
     */
    public function recordData(Model $record): array
    {
        $data = $record->attributesToArray();

        if ($this->mutateRecordDataUsing === null) {
            return $data;
        }

        $mutated = $this->evaluate($this->mutateRecordDataUsing, ['data' => $data]);

        if (! is_array($mutated)) {
            throw new InvalidArgumentException(sprintf('The mutateRecordDataUsing() closure of the view action resolved to %s. Return the data the form is filled with, as an array.', get_debug_type($mutated)));
        }

        /** @var array<string, mixed> $mutated */
        return $mutated;
    }

    /** @param  array<Component>  $components */
    private function fieldsSchema(array $components): static
    {
        foreach ($components as $component) {
            foreach ($component->subtreeComponents() as $field) {
                if ($field instanceof Field) {
                    $field->disabled();
                }
            }
        }

        parent::schema($components);

        if (! $this->hasModalChrome('heading')) {
            $this->modalHeading(self::recordConfirmationHeading('resources.view_title', 'actions.view'));
        }

        // The modal has no submit; a form modal still names the call it would post to.
        return $this->action(static function (): void {})
            ->fillForm(static fn (Model $record, ViewAction $action): array => $action->recordData($record))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(self::chrome('modals.close'));
    }

    /** @param  array<Component>  $components */
    private static function declaresFields(array $components): bool
    {
        return array_any($components, static fn (Component $component): bool => array_any($component->subtreeComponents(), static fn (Component $inner): bool => $inner instanceof Field));
    }
}
