<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The resource view page. The record resolves through the resource's resolveRecord() as
 * EditRecord's does. The Edit action is the page's default header action, beside the heading where
 * v5's generated view page puts it.
 */
class ViewRecord extends Page
{
    use InteractsWithHeader;
    use InteractsWithRecord;
    use InteractsWithResource;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $resource = $this->resource($this->request());

        // The record is given to the container before the author's schema is composed onto it, so
        // every entry the resource declares, however deeply nested, resolves against it. A
        // resource with no infolist yields an empty container rather than an error, which keeps an
        // index-only resource legal.
        return $this->withHeader([$resource::infolist(Infolist::make()->record($this->getRecord()))]);
    }

    /**
     * A relation manager's table for this record, drawn read only as v5 draws a manager on a view
     * page by default: no reorder, and the author declares no write action beside it. The manager's
     * write routes stay open to its edit page.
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

    public function getTitle(): string
    {
        return static::$title ?? $this->chrome('resources.view_title', [
            'label' => $this->getRecordTitle(),
        ]);
    }
}
