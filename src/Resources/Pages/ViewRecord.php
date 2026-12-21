<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\Operation;

/**
 * The resource view page. The record resolves through the resource's resolveRecord() as
 * EditRecord's does. As in v5, the Edit action is the page's default header action, beside the
 * heading.
 */
class ViewRecord extends Page
{
    use InteractsWithHeader;
    use InteractsWithRecord;
    use InteractsWithResource;

    /**
     * @return array<Component>
     */
    #[\Override]
    protected function content(): array
    {
        $resource = $this->resource($this->request());

        $infolist = $resource::infolist(Infolist::make()->record($this->getRecord()));

        // As v5's getDefaultActionSchemaResolver(): the form, drawn disabled, when no infolist is declared.
        if ($infolist->getComponents() === []) {
            $form = $this->disabledForm($resource);

            if ($form !== null) {
                return $this->withHeader([$form]);
            }
        }

        // The record is given to the container before the author's schema is composed onto it, so
        // every entry the resource declares, however deeply nested, resolves against it. A
        // resource with neither yields an empty container rather than an error, which keeps an
        // index-only resource legal.
        return $this->withHeader([$infolist]);
    }

    /**
     * @param  class-string<\Oriel\Oriel\Resources\Resource>  $resource
     */
    private function disabledForm(string $resource): ?Form
    {
        $record = $this->getRecord();

        // A GET form with no submit: nothing here can write.
        $form = $resource::authorForm(
            Form::make($resource::routeUrl('view', ['record' => $record]))->operation(Operation::View)->record($record)->method('get')->withoutSubmit()->disabled(),
        );

        if ($form->getComponents() === []) {
            return null;
        }

        $form->fill($record->attributesToArray())->model($resource::getModel())->fillRelationships($record);
        $resource::prepareForm($form);

        return $form;
    }

    #[\Override]
    protected function authorizeAccess(): void
    {
        PolicyCheck::authorize('view', $this->getRecord());
    }

    #[\Override]
    protected static ?string $navigationIcon = 'eye';

    #[\Override]
    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? self::chrome('resources.view');
    }

    /** As v5's, for a reader who may view the record. */
    #[\Override]
    public static function getSubNavigationUrl(array $parameters = []): ?string
    {
        return static::recordPageUrl($parameters, static fn (string $resource, Model $record): bool => PolicyCheck::allows('view', $record));
    }

    /**
     * A relation manager's table for this record, drawn read only, as in v5: no reorder, and every
     * write action the manager's factories return is hidden. The manager's write routes stay open to
     * its edit page.
     *
     * @param  class-string<RelationManager>  $manager
     */
    protected function relationTable(string $manager): Table
    {
        return $manager::getTable($this->getRecord(), readOnly: true);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $resource = $this->resource($this->request());

        // Only when the resource declares an edit page, since getUrl('edit') throws on an
        // undeclared one, and only for a reader the update route would let save.
        if (! $resource::hasPage('edit') || ! $resource::canWrite('update', $this->getRecord())) {
            return [];
        }

        return [
            Action::make($this->chrome('resources.edit'))
                ->url($resource::getUrl('edit', ['record' => $this->getRecord()])),
        ];
    }

    #[\Override]
    public function getTitle(): string
    {
        return static::$title ?? $this->chrome('resources.view_title', [
            'label' => $this->getRecordTitle(),
        ]);
    }
}
