<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;

/**
 * ADR-0029 R5: the resource list page. The resource's table() is served
 * as-is, with the auto record URL applied around it: rows link to the view or
 * edit page when the author never called recordUrl() (the v5 framework
 * behavior). The auto record URL applies to the Eloquent query() path; a
 * table built on the array records() path sets its own.
 *
 * The "New {label}" Create action is the page's default header action beside
 * the heading (ADR-0100 D1, BREAKING against R5's table toolbar), which is
 * where v5's generated list page puts it. Overriding getHeaderActions()
 * replaces it; the table's own toolbarActions() no longer touch it.
 */
class ListRecords extends Page
{
    use InteractsWithHeader;
    use InteractsWithResource;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $resource = $this->resource($this->request());

        $table = $resource::getTable();

        // VIEW BEFORE EDIT (ADR-0036 E4, BREAKING against ADR-0029 R5).
        // Filament v5's ListRecords iterates the literal list ['view', 'edit']
        // and returns the first that resolves, so view wins where both exist.
        // R5 shipped edit-only and said so explicitly: "the v5 framework
        // behavior with View removed from its precedence". Restoring View
        // restores the precedence.
        //
        // Only for a page the resource actually declares (ADR-0029 amendment):
        // without one there is nothing to auto-link, and the closure would
        // throw per row at serialization for a table with no explicit
        // recordUrl. An author who wants the old destination writes
        // recordUrl() explicitly, which has always won over this default.
        //
        // v5 also consults canView()/canEdit() here. Oriel has no policy layer
        // of its own and reaches authorization through ordinary Laravel
        // middleware and policies, so this precedence is page-registration
        // based only. Recorded in ADR-0036 as a known narrowing.
        foreach (['view', 'edit'] as $page) {
            if (! $resource::hasPage($page)) {
                continue;
            }

            $table->defaultRecordUrl(
                static fn (Model $record): string => $resource::getUrl($page, ['record' => $record]),
            );

            break;
        }

        return $this->withHeader([$table]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $resource = $this->resource($this->request());

        // Only when the resource declares a create page (ADR-0029 amendment):
        // an index-only resource has nothing to link, and getUrl('create')
        // throws on an undeclared page.
        if (! $resource::hasPage('create')) {
            return [];
        }

        return [
            Action::make($this->chrome('resources.create', ['label' => $resource::getModelLabel()]))
                ->url($resource::getUrl('create')),
        ];
    }

    public function getTitle(): string
    {
        return static::$title ?? Str::headline($this->resource($this->request())::getPluralModelLabel());
    }
}
