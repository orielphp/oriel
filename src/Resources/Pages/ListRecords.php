<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The resource list page. The resource's table() is served as-is, with the auto record URL applied
 * around it: rows link to the view or edit page when the author never called recordUrl(), as v5
 * does. The auto URL applies to the Eloquent query() path; a table on the array records() path
 * sets its own.
 *
 * The "New {label}" Create action is the page's default header action beside the heading, where
 * v5's generated list page puts it. Overriding getHeaderActions() replaces it.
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

        // View before edit, as v5's ListRecords iterates ['view', 'edit'] and takes the first that
        // resolves. Only for a page the resource declares: without one there is nothing to link,
        // and the closure would throw per row at serialization. An explicit recordUrl() always
        // wins over this default.
        //
        // v5 also consults canView() and canEdit() here. Oriel reaches authorization through
        // ordinary Laravel middleware and policies, so this precedence is by page registration
        // only.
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

    /** An export action's submit: the table the page draws starts the export. */
    public function export(Request $request, string $action): SymfonyResponse
    {
        return $this->resource($request)::getTable()->export($action, $request);
    }

    /** An import action's submit. */
    public function import(Request $request, string $action): SymfonyResponse
    {
        return $this->resource($request)::getTable()->import($action, $request);
    }

    /** An import action's file, before the submit names it. */
    public function importUpload(Request $request, string $action): JsonResponse
    {
        return $this->resource($request)::getTable()->receiveImportUpload($action, $request);
    }

    /** An import action's example file. */
    public function importExample(Request $request, string $action): StreamedResponse
    {
        return $this->resource($request)::getTable()->importExample($action);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $resource = $this->resource($this->request());

        // Only when the resource declares a create page, since getUrl('create') throws on an
        // undeclared one, and only for a reader the store route would let create.
        if (! $resource::hasPage('create') || ! $resource::canWrite('create')) {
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
