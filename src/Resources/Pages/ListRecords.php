<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Support\PanelsRenderHook;
use Oriel\Oriel\Support\RequestMemo;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The resource list page. The resource's table() is served as-is, with the auto record URL applied
 * around it: rows link to the view or edit page the reader may open when the author never called
 * recordUrl(), as in v5.
 * The auto URL applies to the Eloquent query() path; a table on the array records() path sets its
 * own.
 *
 * The "New {label}" Create action is the page's default header action beside the heading, as in v5.
 * Overriding getHeaderActions() replaces it.
 */
class ListRecords extends Page
{
    use InteractsWithHeader;
    use InteractsWithResource;

    /**
     * @return array<Component>
     */
    #[\Override]
    protected function content(): array
    {
        $resource = $this->resource($this->request());

        $actions = $this->getHeaderActions();
        $table = $this->pageTable()->pageHeaderActions($actions);

        // View before edit, as in v5, each only for a reader that page would let in. An explicit
        // recordUrl() always wins over this default, and a url wins over the default record action.
        $table->defaultRecordUrl(static fn (Model $record): ?string => $resource::getRecordPageUrl($record))->defaultRecordAction();

        // v5's getDefaultActionUrl(): an EditAction or ViewAction with no url and no modal opens the resource's page.
        foreach ([EditAction::KEY => [EditAction::class, 'edit'], ViewAction::KEY => [ViewAction::class, 'view']] as $key => [$class, $page]) {
            $action = $table->findRecordAction($key);

            if ($action instanceof $class && $resource::hasPage($page) && ! $action->hasUrl() && ! $action->opensModal() && ! $action->hasCallback() && ! $action->postsToRoute()) {
                $action->url(static fn (Model $record): string => $resource::getUrl($page, ['record' => $record]));
            }
        }

        $this->withDefaultActions([...$actions, ...$table->actionSearchChildren()]);
        // A row whose cells are all blank still names its link: by the resource's record title, unless the table names its own.
        if (! $table->hasCustomRecordTitle() && $table->getRecordTitleAttribute() === null) {
            $table->recordTitle(static fn (Model $record): string => $resource::getRecordTitle($record));
        }

        return $this->withHeader([...$this->hooked(PanelsRenderHook::ResourcePagesListRecordsTableBefore), $table, ...$this->hooked(PanelsRenderHook::ResourcePagesListRecordsTableAfter)], $actions);
    }

    private ?RequestMemo $tableMemo = null;

    /** The resource's table, built once for this request: the content draws it and a header widget reads its query. */
    private function pageTable(): Table
    {
        return ($this->tableMemo ??= new RequestMemo)->remember(fn (): Table => $this->resource($this->request())::getTable(), request: $this->request());
    }

    /**
     * v5's `getFilteredTableQuery()` (tables/src/Concerns/HasRecords.php, which a widget reads through
     * InteractsWithPageTable): the page table's query with the request's search, filters and tab
     * applied, sort and pagination left out. A clone each time. Null for a table fed by records().
     *
     * @return Builder<covariant Model>|null
     */
    public function getFilteredTableQuery(): ?Builder
    {
        return $this->pageTable()->filteredQuery($this->request());
    }

    /**
     * v5's `getDefaultActionUrl()`, `getDefaultActionModel()` and `getDefaultActionSchemaResolver()`
     * (`Resources/Pages/Page.php:384-438`, `ListRecords.php:91-98`): a CreateAction is of the
     * resource's model and opens the create page where there is one, else a modal of form(); an
     * EditAction with no page of its own draws form() and a ViewAction infolist().
     *
     * @param  array<Component>  $components
     */
    private function withDefaultActions(array $components): void
    {
        $resource = $this->resource($this->request());

        foreach ($components as $component) {
            if ($component instanceof CreateAction && $component->getCustomModel() === null && ! $component->hasRelationship()) {
                $component->model($resource::getModel());
            }

            if ($component instanceof CreateAction && ! $component->opensModal() && ! $component->hasUrl()) {
                $resource::hasPage('create') && $component->getModel() === $resource::getModel()
                    ? $component->url($resource::getUrl('create'))
                    : $component->schema($resource::form(Form::make())->getComponents());
            }

            if ($component instanceof EditAction && ! $component->hasUrl() && ! $component->opensModal() && ! $component->postsToRoute()) {
                $component->schema($resource::form(Form::make())->getComponents());
            }

            if ($component instanceof ViewAction && ! $component->hasUrl() && ! $component->opensModal() && ($entries = $resource::infolist(Infolist::make())->getComponents() ?: $resource::form(Form::make())->getComponents()) !== []) {
                $component->schema($entries);
            }

            $this->withDefaultActions($component->actionSearchChildren());
        }
    }

    /**
     * v5's list tabs, keyed by the `tab` URL value; a null key is the unscoped tab. The resource's
     * getTable() hands them to the table, so every route that rebuilds it sees the active tab
     * (ADR-0157). No request is in hand here.
     *
     * @return array<string|int, Tab>
     */
    public function getTabs(): array
    {
        return [];
    }

    /** v5's default: the first key. */
    public function getDefaultActiveTab(): string|int|null
    {
        return array_key_first($this->getTabs());
    }

    /** The list table with the page's header actions, whose export and import routes it answers. */
    private function tableWithHeaderActions(Request $request): Table
    {
        $this->bindRequest($request);

        return $this->resource($request)::getTable()->pageHeaderActions($this->getHeaderActions());
    }

    /** An export action's submit: the table the page draws starts the export. */
    public function export(Request $request, string $action): SymfonyResponse
    {
        return $this->tableWithHeaderActions($request)->export($action, $request);
    }

    public function import(Request $request, string $action): SymfonyResponse
    {
        return $this->tableWithHeaderActions($request)->import($action, $request);
    }

    /** An import action's file, before the submit names it. */
    public function importUpload(Request $request, string $action): JsonResponse
    {
        return $this->tableWithHeaderActions($request)->receiveImportUpload($action, $request);
    }

    public function importExample(Request $request, string $action): StreamedResponse
    {
        return $this->tableWithHeaderActions($request)->importExample($action);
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

    #[\Override]
    public function getTitle(): string
    {
        return static::$title ?? $this->resource($this->request())::getTitleCasePluralModelLabel();
    }
}
