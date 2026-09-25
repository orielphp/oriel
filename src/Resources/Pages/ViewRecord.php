<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Infolist;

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
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $resource = $this->resource($this->request());

        // Only when the resource declares an edit page: an index-only or view-only resource has
        // nothing to link, and getUrl('edit') would throw on an undeclared page.
        if (! $resource::hasPage('edit')) {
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
            'label' => $this->resource($this->request())::getModelLabel(),
        ]);
    }
}
