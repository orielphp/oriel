<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Infolist;

/**
 * ADR-0036 E4: the resource view page, closing the ADR-0029 R6 deferral.
 *
 * The record resolves from the raw {record} route parameter through the
 * resource's resolveRecord() (findOrFail, so a missing record 404s exactly
 * like implicit binding), the same path EditRecord uses.
 *
 * The Edit action is the page's default header action, beside the heading
 * where v5's generated view page puts it (ADR-0100 D1, which superseded the
 * E4 reasoning that kept it in content() under the heading).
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

        // The record is provided to the container BEFORE the author's schema
        // is composed onto it, so every entry the resource declares, however
        // deeply nested in layout containers, resolves against it (ADR-0036
        // E2). A resource that declares no infolist yields an empty container,
        // which is the no-op default rather than an error: an index-only
        // resource stays legal.
        return $this->withHeader([$resource::infolist(Infolist::make()->record($this->getRecord()))]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $resource = $this->resource($this->request());

        // Only when the resource declares an edit page (the ADR-0029 amendment
        // rule): an index-only or view-only resource has nothing to link, and
        // getUrl('edit') would throw on an undeclared page.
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
