<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Infolist;
use RuntimeException;

/**
 * ADR-0036 E4: the resource view page, closing the ADR-0029 R6 deferral.
 *
 * The record resolves from the raw {record} route parameter through the
 * resource's resolveRecord() (findOrFail, so a missing record 404s exactly
 * like implicit binding), the same path EditRecord uses.
 *
 * The Edit action is an ordinary page-level Action inside content(), not a
 * header-actions concept. Filament v5's base ViewRecord carries no header
 * actions either; its generator writes getHeaderActions() into each generated
 * subclass. Oriel has no page chrome to hang a header on, and inventing one
 * for a single action would be an app shell by another name, which the Page
 * primitive has deliberately avoided since ADR-0029. A header-actions concept
 * is deferred with that reasoning rather than by omission.
 */
class ViewRecord extends Page
{
    use InteractsWithResource;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $resource = $this->resource($this->request());
        $record = $this->record($resource, $this->request());

        $content = [Heading::make($this->getTitle())->level(1)];

        // Only when the resource declares an edit page (the ADR-0029 amendment
        // rule): an index-only or view-only resource has nothing to link, and
        // getUrl('edit') would throw on an undeclared page.
        if ($resource::hasPage('edit')) {
            // Wrapped in a Flex rather than dropped straight into the page's
            // Stack: a Stack is flex-col, so a bare Action child stretches to
            // the full content width and reads as a form submit rather than a
            // page action. Found in the rule 3 visual pass.
            $content[] = Flex::make([
                Action::make((string) trans('oriel::resources.edit'))
                    ->url($resource::getUrl('edit', ['record' => $record])),
            ]);
        }

        // The record is provided to the container BEFORE the author's schema
        // is composed onto it, so every entry the resource declares, however
        // deeply nested in layout containers, resolves against it (ADR-0036
        // E2). A resource that declares no infolist yields an empty container,
        // which is the no-op default rather than an error: an index-only
        // resource stays legal.
        $content[] = $resource::infolist(Infolist::make()->record($record));

        return $content;
    }

    public function getTitle(): string
    {
        return static::$title ?? (string) trans('oriel::resources.view_title', [
            'label' => $this->resource($this->request())::getModelLabel(),
        ]);
    }

    /**
     * @param  class-string<resource>  $resource
     */
    private function record(string $resource, Request $request): Model
    {
        // A URL segment is always a string; nothing else binds {record}
        // because the base Page __invoke consumes no route parameters.
        $key = $request->route('record');

        if (! is_string($key)) {
            throw new RuntimeException(sprintf(
                '%s expects a {record} route parameter; register the route through YourResource::routes().',
                static::class,
            ));
        }

        return $resource::resolveRecord($key);
    }
}
