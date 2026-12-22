<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Generator;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\Layout\Component as LayoutComponent;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanBeStackedOnMobile;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanBeStriped;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanGroupRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanImportRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanPaginateRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanReorderRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanSearchRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanSortRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasArguments;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasChromeAttributes;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasColumnManager;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasColumns;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasContentGrid;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasContentRegions;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasEditableColumns;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasEmptyState;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasFilterLayout;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasFilters;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasHeader;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasQuery;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasQueryStringIdentifier;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasRecordAction;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasRecordActions;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasRecordClasses;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasRecordKey;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasRecordUrl;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasSavedViews;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasSelection;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasSummaries;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasTabs;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasToolbarActions;
use Oriel\Oriel\Schema\Components\Table\Concerns\PersistsStateInSession;
use Oriel\Oriel\Schema\Components\Table\Concerns\ReconcilesSelection;
use Oriel\Oriel\Schema\Components\Table\Concerns\ResolvesRecordPaths;
use Oriel\Oriel\Schema\Components\Table\Concerns\ResolvesSelection;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\CanPoll;
use Oriel\Oriel\Schema\Concerns\FindsSelectFields;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Contracts\DefersLoading;
use Oriel\Oriel\Schema\Enums\DeferTrigger;
use Oriel\Oriel\Schema\Enums\PaginationMode;
use Oriel\Oriel\Schema\Filters\BaseFilter;
use Oriel\Oriel\Schema\Filters\Indicator;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\QueryBuilder\RelationshipConstraint;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\PlaceholderScope;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use UnexpectedValueException;
use WeakMap;

/**
 * A leaf node that computes its props (columns, rows, sort, pagination, empty state) at
 * serialization, so it serializes the same at any depth. query() reads the request, applies the
 * whitelisted sort and bounded pagination, and serializes one page; records() serializes given
 * rows on one page. The security boundary lives here: a row carries only declared column keys plus
 * `_key`, sorting only on sortable() columns, bounded page and size. Configuration comes from the
 * capability concerns.
 *
 * @phpstan-type ResolvedDataSource array{result: LengthAwarePaginator<array-key, mixed>|Paginator<array-key, mixed>|CursorPaginator<array-key, mixed>|Collection<array-key, mixed>, sort: array{column: string, direction: 'asc'|'desc'}|null, search: string|null, columnSearches: array<string, string>, filters: array<string, mixed>, pageOption: int|string|null}
 */
final class Table extends Component implements DefersLoading
{
    /** @var (Closure(string): string)|null */
    private ?Closure $exportUrlUsing = null;

    /** @var list<Component> */
    private array $pageHeaderActions = [];

    /** @var (Closure(string): string)|null the resolver prepareAsyncOptionUrls() received, kept for bindRowAsyncOptionUrls() */
    private ?Closure $asyncOptionsUrlFor = null;

    private ?Closure $recordLabelUsing = null;

    private ?string $modalTableSelectName = null;

    /** Drawn in a table row's modal, so its row actions name the outer row too. */
    private bool $drawnInRowModal = false;

    /** Whether something above it in the row's modal is asked its visibility of that row. */
    private bool|Closure $asksOuterRow = false;

    use CanBeStackedOnMobile;
    use CanBeStriped;
    use CanDeferLoading;
    use CanGroupRecords;
    use CanImportRecords;
    use CanPaginateRecords;
    use CanPoll;
    use CanReorderRecords;
    use CanSearchRecords;
    use CanSortRecords;
    use FindsSelectFields;
    use HasArguments;
    use HasChromeAttributes;
    use HasColumnManager;
    use HasColumns;
    use HasContentGrid;
    use HasContentRegions;
    use HasEditableColumns;
    use HasEmptyState;
    use HasFilterLayout;
    use HasFilters;
    use HasHeader;
    use HasQuery;
    use HasQueryStringIdentifier;
    use HasRecordAction;
    use HasRecordActions;
    use HasRecordClasses;
    use HasRecordKey;
    use HasRecords;
    use HasRecordUrl;
    use HasSavedViews;
    use HasSelection;
    use HasSummaries;
    use HasTabs;
    use HasToolbarActions;
    use PersistsStateInSession;
    use ReconcilesSelection;
    use ResolvesRecordPaths;
    use ResolvesSelection;

    /**
     * The names a serialized row carries for itself beside its columns' keys. A column keyed by
     * one would overwrite it, so Column refuses them at make().
     *
     * @var list<string>
     */
    public const array RESERVED_ROW_KEYS = ['_key', '_url', '_selectable', '_class', '_hiddenActions', '_actionUrls', '_actionProps', '_recordAction', '_label', '_linkAttributes'];

    /** See resolvePage(). */
    private const int MAX_PAGE = 1_000_000_000;

    /** The most keys a request may claim in one list (a selection, an exclude list, a reorder). */
    public const int MAX_CLAIMED_KEYS = 10_000;

    /** The most words a search term may split into, each one more clauses in the query. */
    public const int MAX_SEARCH_WORDS = 50;

    /** @var WeakMap<Request, ResolvedDataSource>|null */
    private ?WeakMap $resolvedDataSources = null;

    private string $id = '';

    private bool $loadsWhenVisible = false;

    /** Required; optional only for the base make() signature. */
    #[\Override]
    public static function make(?string $id = null): static
    {
        if ($id === null || $id === '') {
            throw new InvalidArgumentException('A table requires a non-empty id.');
        }

        $table = self::instantiate();
        $table->id = $id;
        $table->configure();

        return $table;
    }

    #[\Override]
    protected function type(): string
    {
        return 'table';
    }

    #[\Override]
    public function deferredLoadingKey(): string
    {
        return $this->id;
    }

    /**
     * v5's deferLoading() fetches the records once the table mounts (wire:init); `whenVisible`
     * waits for the table to scroll into view, as v5's lazy relation manager does.
     */
    public function deferLoading(bool|Closure $condition = true, bool $whenVisible = false): static
    {
        $this->isLoadingDeferred = $condition;
        $this->loadsWhenVisible = $whenVisible;

        return $this;
    }

    protected function deferredLoadingTrigger(): DeferTrigger
    {
        return $this->loadsWhenVisible ? DeferTrigger::Visible : DeferTrigger::Load;
    }

    private function hasCreateAction(): bool
    {
        foreach ([...$this->headerActions, ...$this->emptyStateActions, ...$this->toolbarActions, ...$this->recordActions] as $action) {
            if ($action instanceof Action && $action->reactiveScopeKey() === CreateAction::KEY) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        if ($this->records !== null && $this->sessionPersistedFamilies() !== []) {
            throw new LogicException(sprintf('The table "%s" asks to persist state in the session, and a records() table never reads state, so there is nothing to remember. Drop the persist call.', $this->id));
        }

        $this->headDeleteBulkActions($this->tableModelLabel());

        $this->prepareForSerialization();

        $this->adoptColumnFooters();

        $state = match (true) {
            $this->records !== null => $this->serializeRecords(),
            $this->isWithheld() => $this->serializeWithheldQuery(request()),
            $this->dataSource !== null => $this->serializeDataSource(request()),
            default => $this->serializeQuery(request()),
        };

        // A records() array is request blind (ADR-0011 D2), so its search and filter controls would change no row: they are omitted (ADR-0011 amendment 2026-12-02).
        $requestBlind = $this->records !== null;

        $props = [
            'id' => $this->id,
            // Inside a row's modal, the table names that row as well as its own.
            ...($this->outerRowFetchers() === [] ? [] : ['record' => PlaceholderScope::KEY_PLACEHOLDER]),
            // The declared tree, containers included, as the author wrote it. A hidden()/visible()
            // column leaves the tree too, so no header, manager entry or search input is offered
            // for it; a container keeps its place and drops its hidden children. A group's members
            // are leaves in their own right, so the group flattens here and travels beside them.
            'columns' => array_values(array_map(
                static fn (Column|LayoutComponent $column): array => $requestBlind
                    ? self::withoutRequestControls($column->toArray())
                    : $column->toArray(),
                array_filter(
                    array_merge(...array_map(
                        static fn (Column|LayoutComponent|ColumnGroup $column): array => $column instanceof ColumnGroup ? $column->getColumns() : [$column],
                        $this->columns,
                    )),
                    static fn (Column|LayoutComponent $column): bool => ! $column instanceof Column || ! $column->isHidden(),
                ),
            )),
        ];

        $columnGroups = $this->columnGroupsProp();

        if ($columnGroups !== []) {
            $props['columnGroups'] = $columnGroups;
        }

        // Its presence tells the client to namespace its query-string writes.
        $queryStringIdentifier = $this->getQueryStringIdentifier();

        if ($queryStringIdentifier !== null) {
            $props['queryStringIdentifier'] = $queryStringIdentifier;
        }

        if ($this->restoredQuery !== []) {
            $props['restoredQuery'] = $this->restoredQuery;
        }

        // Emitted here so the wire follows v5's DOM order: the strip before the table.
        $props = [...$props, ...$this->tabsProps($this->tableState(request())), ...$this->headerProps()];

        // A second rendering mode, told once at table level, as v5's hasColumnsLayout switches
        // branches.
        if ($this->hasColumnsLayout()) {
            $props['columnsLayout'] = true;
        }

        if ($this->isStackedOnMobile()) {
            $props['stackedOnMobile'] = true;
        }

        $contentGrid = $this->resolvedContentGrid();

        if ($contentGrid !== null) {
            $props['contentGrid'] = $contentGrid;
        }

        if ($this->hasReorderableColumns()) {
            $props['reorderableColumns'] = true;
        }

        if ($this->persistsColumns() && ! $this->hasColumnManager()) {
            throw new InvalidArgumentException(sprintf('The table "%s" calls persistColumnsUsing() and has no column manager: no column is toggleable() and reorderableColumns() is off, so the reader has no column state to keep.', $this->id));
        }

        // A toggleable column or reorderableColumns() draws a manager, as the renderer decides.
        if ($this->hasColumnManager()) {
            $columnManager = $this->columnManagerProps();

            if ($columnManager !== []) {
                $props['columnManager'] = $columnManager;
            }
        }

        if (! $requestBlind && $this->hasSearchableColumn()) {
            $search = ['enabled' => true];

            if ($state['search'] !== null) {
                $search['value'] = $state['search'];
            }

            // On the search object: meaningless without it.
            $search += $this->searchTimingProps();

            $props['search'] = $search;
        }

        // Independent of the global search: a column searchable only individually still needs its
        // applied term on the wire.
        if ($state['columnSearches'] !== []) {
            $props['columnSearches'] = $state['columnSearches'];
        }

        if (! $requestBlind) {
            $props = [...$props, ...$this->filtersProps($state['filters'])];
        }

        $props = [...$props, ...$this->recordActionsProps()];

        // Plain actions, bulk actions and groups in document order; the renderer adds the
        // selection column when it finds a bulk action.
        $props = [...$props, ...$this->toolbarActionsProps()];

        // `selectable` travels only when no bulk action already implies the checkbox column.
        $props = [...$props, ...$this->selectionProps(), ...$this->filterSelectionProps(), ...($requestBlind ? [] : $this->filterLayoutProps())];

        if ($this->filters !== [] && ! $requestBlind) {
            $props = [...$props, ...$this->filterChromeOverrides()['props']];
        }

        // Only when both a sequence column and a url are declared (assertReorderIsComplete()
        // refuses half).
        $props = [...$props, ...$this->reorderProps($this->tableState(request()))];

        // The raw request slice travels beside the expanded state: overridden and drifted families
        // are both differences between the two.
        $props = [...$props, ...$this->savedViewProps(
            $this->tableState(request()),
            $this->rawTableState(request()),
        )];

        // Present only after a handler called reconcileSelection(), even when empty: presence is
        // the instruction to replace.
        $props = [...$props, ...$this->reconciledSelectionProps()];

        // Table level, evaluated once, not part of the row's `_key`/`_url`.
        if ((bool) $this->evaluate($this->openRecordUrlInNewTab)) {
            $props['recordUrlOpensInNewTab'] = true;
        }

        $props = [...$props, ...$this->recordLinkAttributeProps(), ...$this->chromeAttributeProps()];

        // Table level; the per-record question is recordClasses().
        if ($this->isStriped()) {
            $props['striped'] = true;
        }

        if ($state['rows'] !== []) {
            $props['rows'] = $state['rows'];
        }

        if (! $this->isWithheld() && ($mounted = $this->mountedRecordActionProp(request())) !== null) {
            $props['mountedRecordAction'] = $mounted;
        }

        // Keyed by column, so hiding or reordering a column moves its summary client side.
        if ($state['summaries'] !== []) {
            $props['summaries'] = $state['summaries'];
        }

        if ($state['sort'] !== null) {
            $props['sort'] = $state['sort'];
        }

        // `groupOptions` (the selector's choices), `group` (the active grouping, shaped like
        // `sort`, with the collapse flags) and `groups` (this page's runs), each omitted when
        // empty.
        $groupOptions = $this->groupOptions();

        if ($groupOptions !== []) {
            $props['groupOptions'] = $groupOptions;

            if ($this->hidesGroupingDirection()) {
                $props['groupDirectionHidden'] = true;
            }
        }

        if ($state['group'] !== null) {
            $props['group'] = $state['group'];

            // Only while a group is active: the client then draws summary rows and nothing else.
            if ($this->isGroupsOnly()) {
                $props['groupsOnly'] = true;
            }
        }

        if ($state['groups'] !== []) {
            $props['groups'] = $state['groups'];
        }

        // `paginated(false)` omits the block.
        if ($state['pagination'] !== null) {
            $props['pagination'] = $state['pagination'];
        }

        // The heading is always present, the author's or v5's "No :model".
        $emptyStateHeading = $this->evaluate($this->emptyStateHeading);
        $props['emptyStateHeading'] = $emptyStateHeading ?? $this->chrome('tables.empty_heading', ['model' => $this->tablePluralModelLabel()]);

        // v5's Table::setUp(): "Create a :model to get started." when the table has a `create` action.
        $emptyStateDescription = $this->evaluate($this->emptyStateDescription) ?? ($this->hasCreateAction() ? $this->chrome('tables.empty_description', ['model' => $this->tableModelLabel()]) : null);

        if ($emptyStateDescription !== null) {
            $props['emptyStateDescription'] = $emptyStateDescription;
        }

        // A registry icon name, and ordinary Action nodes as the header serializes them.
        $emptyStateIcon = $this->evaluate($this->emptyStateIcon);

        if (is_string($emptyStateIcon) && $emptyStateIcon !== '') {
            $props['emptyStateIcon'] = $emptyStateIcon;
        }

        if ($this->emptyStateActions !== []) {
            $props['emptyStateActions'] = array_map(
                static fn (Action $action): array => $action->toNode(),
                $this->emptyStateActions,
            );
        }

        $props['translations'] = $this->translations();

        // Reloads the table's region, so Envelope's poll placement guard already refuses a polling
        // table outside one. Suppressed while reordering, as in v5, so a poll cannot replace rows
        // mid-drag; and withheld until the deferred records arrive.
        if (! $this->isWithheld() && ! $this->isReordering($this->tableState(request()))) {
            $props = [...$props, ...$this->pollProps()];
        }

        // The props every node takes from the shared concerns (a grid child's columnSpan(),
        // columnStart() and columnOrder()); the table writes none of its own into that bag.
        return [...$props, ...parent::resolveProps()];
    }

    /**
     * Every guard and preparation the serialization depends on, in the order the first throw is
     * observed: the structural guards, the two columns-layout refusals (reorderable columns,
     * groups), the source-specific refusals, the relationship and async
     * select wiring, the sort, selection, reorder and saved-view checks, the export and import
     * preparation, and the two records() refusals.
     */
    private function prepareForSerialization(): void
    {
        if ($this->columns === []) {
            throw new InvalidArgumentException('A table requires at least one column.');
        }

        // Re-run here: the author may chain ->toggleable() on a column after handing it to
        // columns().
        $this->guardLayoutColumns();
        $this->guardColumnGroups();
        $this->guardColumnGroupFixedBlocks();
        $this->guardStriping();
        $this->guardStackedOnMobile();
        $this->guardContentGrid();
        $this->guardRecordActionsPosition();
        $this->assertRecordActionsBindNoKeys();
        $this->assertRecordVisibilityIsAddressable();
        $this->assertActionKeysAreUnique();
        $this->assertDefaultGroupIsDeclared();
        $this->assertGroupsOnlyRendersSomething();
        $this->assertDefaultPageOptionIsOffered();
        $this->assertPaginationModeIsDrawable();
        $this->assertClosureSourceIsServable();
        $this->assertSelectionResolverHasASource();
        $this->assertQueryScopesHaveAQuery();
        $this->assertTabsAreServable();
        $this->assertBaseFiltersHaveQueries();

        // Refused rather than silently ignored: columns-layout mode cannot reorder columns.
        if ($this->hasColumnsLayout() && (bool) $this->evaluate($this->reorderableColumns)) {
            throw new InvalidArgumentException(
                'This table calls reorderableColumns() and declares layout columns: columns-layout mode initialises no column manager, so there is no header grip to drag. Drop one or the other.',
            );
        }

        // Refused: grouping a columns-layout list would need a bare div inside the `role="list"`,
        // an ARIA violation, and doing it correctly is a second rendering of the feature.
        if ($this->hasColumnsLayout() && $this->hasGroups()) {
            throw new InvalidArgumentException(
                'This table declares groups() and layout columns: columns-layout mode renders a list of records rather than a table body, so there is no row to put a group header between. Drop one or the other.',
            );
        }

        // jsonPath() compiles a path to SQL on the query branch; a records() source has none, so
        // the flag would be a no-op. Checked here because either setter may come first.
        if ($this->records !== null) {
            foreach ($this->flatColumns as $column) {
                if ($column->jsonPath) {
                    throw new InvalidArgumentException(sprintf(
                        'The column [%s] calls jsonPath(), but this table is fed by records(): an array source has no model and no SQL, so there is nothing for the flag to compile against. Feed the table with query() instead.',
                        $column->key,
                    ));
                }
            }
        }

        // Action-schema relationship selects resolve against the table's query model; a records()
        // table has none, so such a field fails in its own resolution.
        if ($this->query !== null) {
            foreach ($this->relationshipFieldsIn(self::visibleActions([...$this->recordActions, ...$this->toolbarActions])) as $field) {
                $field->resolveUsingModel($this->query->getModel()::class);
            }
        }

        $this->bindRelationshipColumns();

        // Again at serialization, for actions added after prepareAsyncOptionUrls().
        if ($this->asyncOptionsUrlFor !== null) {
            $this->injectAsyncOptionUrls($this->actionSchemaChildren(), $this->asyncOptionsUrlFor);
        }

        // Every declared pair: a tiebreaker on an undeclared column would order by something
        // unseen and reach SQL as a plain identifier. The one exception is the query model's key
        // as a tiebreaker, which the key sort orders by anyway, so stating it only chooses its
        // direction.
        $key = $this->query?->getModel()->getKeyName();

        foreach ($this->declaredSortColumns() as $position => $column) {
            if ($position > 0 && $column === $key) {
                continue;
            }

            if (! $this->hasColumn($column)) {
                throw new InvalidArgumentException(sprintf('The default sort column "%s" is not a declared column.', $column));
            }
        }

        $this->assertSelectionSupportsBulkActions();
        $this->assertReorderIsComplete();
        $this->assertSavedViewsAreComplete();

        foreach ($this->exportActions() as $key => $export) {
            if ($this->query === null) {
                throw new LogicException(sprintf('The table "%s" carries an export action and is fed by records(): an export reads its rows through a query in a queued job. Feed the table with query().', $this->id));
            }

            $export->prepareExport($this->exportVisibleColumnKeys(), $this->exportUrlUsing === null ? null : ($this->exportUrlUsing)($key));
        }

        $this->prepareImportActions();

        // A records() table's data is already computed, so deferring withholds no work.
        if ($this->records !== null && $this->isLoadingDeferred()) {
            throw new InvalidArgumentException(sprintf(
                'The table "%s" calls deferLoading() and is fed by records(): its records were built before the page serialized, so deferring them saves nothing. Feed it with query() or drop deferLoading().',
                $this->id,
            ));
        }
    }

    /**
     * The `filters` list, each filter's wire form with its applied value and chips, and the
     * `liveFilters` opt-out. Nothing without filters.
     *
     * @param  array<string, mixed>  $appliedFilters
     * @return array<string, mixed>
     */
    private function filtersProps(array $appliedFilters): array
    {
        if ($this->filters === []) {
            return [];
        }

        // The query path already did this in resolveFilters(); a records() table fails loudly
        // here.
        $this->prepareFilters();

        $props = ['filters' => array_map(static fn (BaseFilter $filter): array => self::filterWire($filter, $appliedFilters), $this->filters)];

        // Deferred application is the default, so the opt-out travels.
        if (! $this->isDeferredFilters()) {
            $props['liveFilters'] = true;
        }

        return $props;
    }

    /**
     * @param  array<string, mixed>  $appliedFilters
     * @return array<string, mixed>
     */
    private static function filterWire(BaseFilter $filter, array $appliedFilters): array
    {
        $wire = $filter->toArray();
        $indicators = [];

        // Field-keyed for every filter type, so the client writes
        // `filter[name][field]=value` without per-type knowledge.
        if (array_key_exists($filter->name(), $appliedFilters)) {
            $applied = $appliedFilters[$filter->name()];
            $value = $filter->wireValue($applied);

            if ($value !== []) {
                $wire['value'] = $value;
            }

            // A lazy filter's options did not ride the node, so the applied value's
            // pair travels. Resolved here: toArray() runs before the applied value is
            // known.
            if ($filter instanceof SelectFilter && ($pairs = $filter->selectedOptions($applied)) !== []) {
                $wire['selectedOptions'] = $pairs;
            }

            // The server writes every chip from the applied value, so a chip never
            // describes a state the rows are not in. Emitted even under
            // hiddenFilterIndicators(): the trigger's badge counts them.
            $indicators = $filter->indicators($applied);
        } elseif ($filter->appliesWhenAbsent()) {
            // A filter that applies while absent (a closure default range) is asked
            // for chips too, as v5 asks every filter.
            $indicators = $filter->indicators(null);
        }

        if ($indicators !== []) {
            $wire['indicators'] = array_map(static fn (Indicator $indicator): array => $indicator->toArray(), $indicators);
        }

        return $wire;
    }

    /** @return array<string, mixed> */
    private function recordActionsProps(): array
    {
        $visibleRecordActions = array_values(array_filter(
            $this->recordActions,
            static fn (Action|ActionGroup $action): bool => $action->isVisible(),
        ));

        if ($visibleRecordActions === []) {
            return [];
        }

        $props = ['recordActions' => array_map(
            static fn (Action|ActionGroup $action): array => $action->toNode(),
            $visibleRecordActions,
        )];

        // Minimised against the mode's own default, as v5's default is mode-derived.
        $position = $this->getRecordActionsPosition();

        if ($position !== $this->defaultRecordActionsPosition()) {
            $props['recordActionsPosition'] = $position->value;
        }

        // Minimised against a default derived from the position.
        $alignment = $this->getRecordActionsAlignment();

        if ($alignment !== $this->defaultRecordActionsAlignment()) {
            $props['recordActionsAlignment'] = $alignment->value;
        }

        return $props;
    }

    /** @return array<string, mixed> */
    private function toolbarActionsProps(): array
    {
        $visibleToolbarActions = array_values(array_filter(
            $this->toolbarActions,
            static fn (Action|ActionGroup $action): bool => $action->isVisible(),
        ));

        return $visibleToolbarActions === [] ? [] : ['toolbarActions' => array_map(
            static fn (Action|ActionGroup $action): array => $action->toNode(),
            $visibleToolbarActions,
        )];
    }

    /**
     * Only the strings an active feature renders, resolved at serialization; the renderer keeps
     * English only as a fallback for a missing key.
     *
     * @return array<string, string>
     */
    private function translations(): array
    {
        $translations = [];

        if ($this->isPaginated()) {
            $translations = [
                'paginationPrevious' => $this->chrome('tables.pagination_previous'),
                'paginationNext' => $this->chrome('tables.pagination_next'),
                'paginationMore' => $this->chrome('tables.pagination_more'),
                'paginationSummary' => $this->chrome('tables.pagination_summary'),
            ];

            // A records() array never reads perPage, so it draws no select (ADR-0011 amendment, round 27).
            if ($this->records === null) {
                $translations['perPage'] = $this->chrome('tables.per_page');
                $translations['perPageAll'] = $this->chrome('tables.per_page_all');
            }

            if ($this->hasExtremePaginationLinks()) {
                $translations['paginationFirst'] = $this->chrome('tables.pagination_first');
                $translations['paginationLast'] = $this->chrome('tables.pagination_last');
            }
        }

        // v5's label for the list tab strip (`list-records.tabs.label`).
        if ($this->tabs !== []) {
            $translations['tabsLabel'] = $this->chrome('tables.tabs_label');
        }

        // The search, filter and filtered empty strings belong to controls a records() array does not draw.
        $requestAware = $this->records === null;

        if ($requestAware && $this->hasSearchableColumn()) {
            // An author's placeholder replaces the localized string; one string serves the
            // placeholder and the accessible name.
            $translations['search'] = $this->resolvedSearchPlaceholder() ?? $this->chrome('tables.search');
        }

        // The direction strings reuse the columns-layout sort ones.
        if ($this->hasGroups()) {
            $translations['group'] = $this->chrome('tables.group');
            $translations['groupBy'] = $this->chrome('tables.group_by');
            $translations['groupNone'] = $this->chrome('tables.group_none');
            $translations['groupCollapse'] = $this->chrome('tables.group_collapse');
            $translations['groupContinued'] = $this->chrome('tables.group_continued');

            if (! $this->hidesGroupingDirection()) {
                $translations['sortDirection'] = $this->chrome('tables.sort_direction');
                $translations['sortAscending'] = $this->chrome('tables.sort_ascending');
                $translations['sortDescending'] = $this->chrome('tables.sort_descending');
            }

            if ($this->isSelectionEnabled()) {
                $translations['groupSelect'] = $this->chrome('tables.group_select');
            }
        }

        if ($requestAware && $this->filters !== []) {
            $translations['filters'] = $this->chrome('tables.filters');
            $translations['filterAny'] = $this->chrome('tables.filter_any');
            $translations['filtersReset'] = $this->chrome('tables.filters_reset');
            $translations['clearFilters'] = $this->chrome('tables.clear_filters');
            $translations['removeFilter'] = $this->chrome('tables.remove_filter');

            if ($this->isDeferredFilters()) {
                $translations['filtersApply'] = $this->chrome('tables.filters_apply');
            }

            // Reuses the form-side keys.
            if ($this->hasSearchableFilter()) {
                $translations['filterSearchPrompt'] = $this->chrome('forms.select_search_prompt');
                $translations['filterLoading'] = $this->chrome('forms.select_loading');
                $translations['filterNoResults'] = $this->chrome('forms.select_no_results');
                $translations['filterNoOptions'] = $this->chrome('forms.select_no_options');
            }

            // A replaced label overwrites its key in place, so the renderer needs no precedence
            // rule.
            $translations = [...$translations, ...$this->filterChromeOverrides()['labels']];
        }

        if ($requestAware && ($this->hasSearchableColumn() || $this->filters !== [])) {
            $translations['filteredEmptyHeading'] = $this->chrome('tables.filtered_empty_heading');
            $translations['filteredEmptyDescription'] = $this->chrome('tables.filtered_empty_description');
            $translations['filteredEmptyReset'] = $this->chrome('tables.filtered_empty_reset');
        }

        if ($this->recordActions !== []) {
            $translations['actions'] = $this->resolvedRecordActionsColumnLabel() ?? $this->chrome('tables.actions');
        }

        // Family labels travel as a map because `unresolved` carries family keys, which tests
        // assert and translations survive.
        if ($this->hasSavedViews()) {
            $translations['savedViews'] = $this->chrome('tables.saved_views');
            $translations['savedViewsClear'] = $this->chrome('tables.saved_views_clear');
            $translations['savedViewShared'] = $this->chrome('tables.saved_views_shared');
            $translations['savedViewDefault'] = $this->chrome('tables.saved_views_default');
            $translations['savedViewModified'] = $this->chrome('tables.saved_views_modified');
            $translations['savedViewUnresolved'] = $this->chrome('tables.saved_view_unresolved');
            $translations['savedViewUnknown'] = $this->chrome('tables.saved_view_unknown');

            foreach ($this->registeredSavedConfigurations() as $view) {
                if ($view instanceof SavedView && $view->isShortcut()) {
                    $translations['savedViewShortcuts'] = $this->chrome('tables.saved_view_shortcuts');

                    break;
                }
            }

            foreach (SavedView::CAPTURED_PARAMETERS as $family) {
                // Only a table with tabs can store or drift one.
                if ($family === 'tab' && $this->tabs === []) {
                    continue;
                }

                $translations['savedViewFamily'.str_replace('_', '', ucwords($family, '_'))] = $this->chrome("tables.saved_view_family_{$family}");
            }

            if ($this->savedViewsSave !== null) {
                $translations['savedViewsSave'] = $this->chrome('tables.saved_views_save');
                $translations['savedViewsSaveHeading'] = $this->chrome('tables.saved_views_save_heading');
                $translations['savedViewsSaveLabel'] = $this->chrome('tables.saved_views_save_label');
                $translations['savedViewsSaveConfirm'] = $this->chrome('tables.saved_views_save_confirm');
                $translations['savedViewsSaveCancel'] = $this->chrome('tables.saved_views_save_cancel');
                $translations['savedViewsSaveColumns'] = $this->chrome('tables.saved_views_save_columns');
            }

            if ($this->savedViewsDelete !== null) {
                $translations['savedViewDelete'] = $this->chrome('tables.saved_views_delete');
            }
        }

        if ($this->isWithheld()) {
            $translations['loading'] = $this->chrome('tables.loading');
        }

        // The row headings ride the rows; these name the region.
        if ($this->hasSummarizedColumn()) {
            $translations['summary'] = $this->chrome('tables.summary');
        }

        // Only when the layout has something to sort, as in v5.
        if ($this->hasColumnsLayout()) {
            if ($this->records === null && $this->hasSortableColumn()) {
                $translations['sortBy'] = $this->chrome('tables.sort_by');
                // Replaces the localized string, like the search placeholder.
                $translations['sortNone'] = $this->resolvedDefaultSortOptionLabel() ?? $this->chrome('tables.sort_none');
                $translations['sortDirection'] = $this->chrome('tables.sort_direction');
                $translations['sortAscending'] = $this->chrome('tables.sort_ascending');
                $translations['sortDescending'] = $this->chrome('tables.sort_descending');
            }

            if ($this->hasCollapsibleContainer()) {
                $translations['toggleRowDetails'] = $this->chrome('tables.toggle_row_details');
            }
        }

        // The copy trigger's name and the clipboard-failure report.
        if ($this->hasCopyableColumn()) {
            $translations['copy'] = $this->chrome('tables.copy');
            $translations['copyFailed'] = $this->chrome('tables.copy_failed');
        }

        // The composed control name, the pending announcement and the failure toast title.
        if ($this->hasEditableColumn()) {
            $translations['editCell'] = $this->chrome('tables.edit_cell');
            $translations['editSaving'] = $this->chrome('tables.edit_saving');
            $translations['editFailed'] = $this->chrome('tables.edit_failed');
            // Kept table-scoped: moving it into the shared bag would break a shipped translation
            // key.
            $translations['editExpired'] = $this->chrome('tables.edit_expired');
        }

        // Only with a per-row options select: a fetched list is briefly absent, and a per-row list
        // may be empty for one row only. Both need a word.
        if ($this->hasPerRecordOptionsColumn()) {
            $translations['editOptionsLoading'] = $this->chrome('tables.edit_options_loading');
            $translations['editOptionsEmpty'] = $this->chrome('tables.edit_options_empty');
        }

        // A third string: "this row offers nothing" and "nothing matches what you typed" are
        // different facts. The key is the form side's.
        if ($this->hasSearchableOptionsColumn()) {
            $translations['editOptionsNoResults'] = $this->chrome('forms.select_no_results');
        }

        // Record-scoped keys: `:label` names a row, not a column.
        if ($this->isReorderable()) {
            // The toggle's labels go through the trigger customiser, so an author's label replaces
            // the localized string in place.
            $translations['reorderRecords'] = $this->reorderTriggerLabel(isReordering: false);
            $translations['reorderRecordsDone'] = $this->reorderTriggerLabel(isReordering: true);
            $translations['reorderRecord'] = $this->chrome('tables.reorder_record');
            $translations['reorderRecordUp'] = $this->chrome('tables.reorder_record_up');
            $translations['reorderRecordDown'] = $this->chrome('tables.reorder_record_down');
            $translations['reorderRecordGrabbed'] = $this->chrome('tables.reorder_record_grabbed');
            $translations['reorderRecordMoved'] = $this->chrome('tables.reorder_record_moved');
            $translations['reorderRecordDropped'] = $this->chrome('tables.reorder_record_dropped');
            $translations['reorderRecordCancelled'] = $this->chrome('tables.reorder_record_cancelled');
            $translations['reorderRecordSaved'] = $this->chrome('tables.reorder_record_saved');
            $translations['reorderRecordFailed'] = $this->chrome('tables.reorder_record_failed');
        }

        // The dropdown label, its reset action and the per-column toggle aria.
        if ($this->hasColumnManager()) {
            // An author's trigger label replaces the localized string in place.
            $translations['columnManager'] = $this->columnManagerTrigger()['label'];
            $translations['columnManagerReset'] = $this->chrome('tables.column_manager_reset');
            $translations['toggleColumn'] = $this->chrome('tables.toggle_column');

            if ($this->persistsColumns()) {
                $translations['columnsSaveFailed'] = $this->chrome('tables.columns_save_failed');
                $translations['editExpired'] = $this->chrome('tables.edit_expired');
            }

            // Reuses the deferred filters' "Apply": it means the same on both surfaces.
            if ((bool) $this->evaluate($this->deferColumnManager)) {
                $translations['filtersApply'] ??= $this->chrome('tables.filters_apply');
            }
        }

        // The header grip aria and the grab-and-move announcements, interpolated client side.
        if ($this->hasReorderableColumns()) {
            $translations['reorderColumn'] = $this->chrome('tables.reorder_column');
            $translations['reorderGrabbed'] = $this->chrome('tables.reorder_grabbed');
            $translations['reorderMoved'] = $this->chrome('tables.reorder_moved');
            $translations['reorderDropped'] = $this->chrome('tables.reorder_dropped');
            $translations['reorderCancelled'] = $this->chrome('tables.reorder_cancelled');
        }

        // Gated on the selection, not the bulk action: a selectable() table without one still
        // draws checkboxes, a banner and a count. The count interpolates client side.
        if ($this->isSelectionEnabled()) {
            $translations['selectedCount'] = $this->chrome('tables.selected_count');
            $translations['clearSelection'] = $this->chrome('tables.clear_selection');
            $translations['selectRow'] = $this->chrome('tables.select_row');
            $translations['selectPage'] = $this->chrome('tables.select_page');
        }

        // The one string that belongs to the bulk actions.
        if ($this->hasBulkAction(visibleOnly: true)) {
            $translations['bulkActions'] = $this->chrome('tables.bulk_actions');
        }

        // The select-all-matching offer and banner, interpolated with `:total`; the exit control
        // reuses the clear-selection label. Emitted after bulkActions to keep key order.
        // selectCurrentPageOnly() suppresses the offer in the renderer; the banner still reports a
        // count.
        if ($this->isSelectionEnabled()) {
            $translations['selectAllMatching'] = $this->chrome('tables.select_all_matching');
            $translations['allSelected'] = $this->chrome('tables.all_selected');
        }

        if ($this->isSelectionEnabled() && $this->getMaxSelectableRecords() !== null) {
            $translations['selectionCapReached'] = $this->chrome('tables.selection_cap_reached');
        }

        return $translations;
    }

    /**
     * The page header actions of the page that draws this table, a list page's getHeaderActions(),
     * whose export and import actions this table answers as its own header's, as v5 exports the
     * table's query from the page header. The page draws them; the table does not.
     *
     * @internal
     *
     * @param  array<Component>  $actions
     */
    public function pageHeaderActions(array $actions): static
    {
        $this->pageHeaderActions = array_values($actions);

        $url = $this->exportUrlUsing;

        if ($url !== null) {
            foreach ($this->exportActions() as $key => $export) {
                $export->prepareExport($this->exportVisibleColumnKeys(), $url($key));
            }
        }

        $this->prepareImportActions();

        return $this;
    }

    /**
     * Where each export action posts, by its key: a resource's or relation manager's export route.
     * An export action outside such a table names its own action().
     *
     * @param  Closure(string): string  $url
     */
    public function exportUrlUsing(Closure $url): static
    {
        $this->exportUrlUsing = $url;

        // At once as well as at render: a modal's re-evaluation serializes the action on its own.
        foreach ($this->exportActions() as $key => $export) {
            $export->prepareExport($this->exportVisibleColumnKeys(), $url($key));
        }

        return $this;
    }

    /**
     * Starts the export the named export action's submit asked for, from the reader's search,
     * filters and sort, or from the selection for an export bulk action. A resource's and a
     * relation manager's export routes call this; so does an application's own route for a table on
     * its page.
     */
    public function export(string $action, Request $request): SymfonyResponse
    {
        $export = $this->exportActions(apart: true)[$action] ?? abort(404);

        abort_unless($export->isAuthorized(), 403);

        if ($this->query === null) {
            throw new LogicException(sprintf('The table "%s" is fed by records(), and an export reads its rows through a query in a queued job. Feed the table with query().', $this->id));
        }

        $export->prepareExport($this->exportVisibleColumnKeys(), null);
        $state = $this->tableState($request);

        if ($export->exportsSelection()) {
            $query = $this->exportOrder($this->requireTabbedQuery($request), $state);

            // The selection names rows by the table's own key, a pivot key on a relation
            // manager's pivot rows, and the export reads records by their model key.
            $keys = $this->constrainToRowKeys(clone $query, $this->selectedKeys($request))->pluck($query->getModel()->getQualifiedKeyName())->all();

            return $export->startExport($request, $query, array_values(array_map(static fn (mixed $key): string => is_scalar($key) ? (string) $key : '', $keys)));
        }

        $query = $this->searchedAndFilteredQuery($request) ?? $this->requireTabbedQuery($request);

        return $export->startExport($request, $this->exportOrder($query, $state));
    }

    /**
     * A request blind table's column node without the flags of the controls it does not draw: its
     * search inputs and its sortable header, a container's children included.
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function withoutRequestControls(array $node): array
    {
        if (isset($node['children']) && is_array($node['children'])) {
            /** @var list<array<string, mixed>> $children */
            $children = $node['children'];
            $node['children'] = array_map(self::withoutRequestControls(...), $children);
        }

        return array_diff_key($node, ['searchable' => true, 'individuallySearchable' => true, 'sortable' => true]);
    }

    /** An action and every member of a group, asked for authorization apart from their other conditions. */
    private static function askApart(Component $action): void
    {
        $action instanceof ActionGroup ? $action->eachAction(static function (Action $member): void {
            $member->askAuthorizationApart();
        }) : ($action instanceof Action ? $action->askAuthorizationApart() : null);
    }

    /**
     * The reader's sort, or the reorder column while reordering, and never the grouping.
     *
     * @param  Builder<covariant Model>  $query
     * @param  array<string, mixed>  $state
     * @return Builder<covariant Model>
     */
    private function exportOrder(Builder $query, array $state): Builder
    {
        return $this->applyOrder($query, $this->isReordering($state) ? $this->reorderOrder() : $this->resolveOrder($state));
    }

    /**
     * Every export action among the table's header and toolbar actions, groups included, by key.
     *
     * `$apart` asks authorization apart from the other conditions, as the page call route does: a
     * route then finds an export authorize() refuses and answers it with 403, where a hidden or
     * disabled one is not found (decision D10).
     *
     * @param  list<Component>|null  $actions
     * @return array<string, ExportAction|ExportBulkAction>
     */
    private function exportActions(?array $actions = null, bool $apart = false): array
    {
        $found = [];

        foreach ($actions ?? [...$this->headerActions, ...$this->toolbarActions, ...$this->pageHeaderActions] as $action) {
            if ($apart) {
                self::askApart($action);
            }

            // A hidden or disabled export answers no request, as v5 refuses to call it.
            if (! $action->isVisible()) {
                continue;
            }

            if ($action instanceof ActionGroup) {
                $found = [...$found, ...$this->exportActions($action->componentChildren(), $apart)];
            } elseif (($action instanceof ExportAction || $action instanceof ExportBulkAction) && ! $action->isDisabled() && ($apart || $action->refusedUnderNotification() === null) && $action->reactiveScopeKey() !== null) {
                $found[$action->reactiveScopeKey()] = $action;
            }
        }

        return $found;
    }

    /** @return list<string> */
    private function exportVisibleColumnKeys(): array
    {
        return array_values(array_map(
            static fn (Column $column): string => $column->key,
            array_filter($this->flatColumns, static fn (Column $column): bool => ! $column->isHidden() && ! $column->isToggledHiddenByDefault()),
        ));
    }

    /**
     * The row a key names, through the query with the reader's search and filters; null for a
     * records() source or a key outside the query. v5's resolveTableRecord() applies the filters
     * only, so a row outside the reader's search resolves there and not here.
     */
    public function findRecord(string $key, Request $request): ?Model
    {
        $query = $this->searchedAndFilteredQuery($request, isResolvingRecord: true);

        return $query === null ? null : $this->constrainToRowKeys($query, [$key])->first();
    }

    /**
     * v5's `resolveTableRecord()` for a table whose rows are arrays: the static row under the key,
     * or the row the records() closure returns under it for the reader's state. Null on a query
     * table, or for a key no row carries.
     *
     * @return array<string, mixed>|null
     */
    public function findArrayRecord(string $key, Request $request): ?array
    {
        $items = match (true) {
            $this->records !== null => $this->records,
            $this->dataSource !== null => $this->dataSourceItems($this->resolveDataSource($request)['result']),
            default => [],
        };

        $row = $this->keyedDataSourceRows($items)[$key] ?? null;

        return is_array($row) ? $row : null;
    }

    /**
     * The actions a click on a column's value fires, which the page's walk does not reach.
     *
     * @internal
     *
     * @return list<Action>
     */
    public function columnActions(): array
    {
        $found = [];

        foreach ($this->flatColumns as $column) {
            if (($action = $column->cellAction()) !== null) {
                $found[] = $action;
            }
        }

        return $found;
    }

    /**
     * Marks a table in a page's widget band, which draws as a card like the band's stat and chart
     * cards, as v5's TableWidget draws its table container framed.
     *
     * @internal
     */
    public function drawnAsWidget(): static
    {
        return $this->prop('widget', true);
    }

    /**
     * Marks a table drawn in a table row's modal, by the row action whose modal draws it.
     *
     * @internal
     */
    public function drawnInRowModal(bool|Closure $asksOuterRow): static
    {
        $this->drawnInRowModal = true;
        // A table with no query finds no row by key, so its row actions name none. A closure is
        // asked when a request needs the answer, so a condition chained onto the opener after the
        // table took it still counts.
        $this->asksOuterRow = $asksOuterRow instanceof Closure
            ? fn (): bool => $asksOuterRow() && $this->query !== null
            : $asksOuterRow && $this->query !== null;

        // Its row actions registered before the opener drew it, so they take the outer row's
        // lineage now.
        foreach ($this->recordActions as $action) {
            $action->placeholderScope(PlaceholderScope::Row, asksOuterRow: $this->asksOuterRow, tableInRowModal: true);
        }

        return $this;
    }

    /**
     * @internal
     */
    public function namesOuterRow(): bool
    {
        return $this->drawnInRowModal;
    }

    /**
     * The row actions naming their row, which inside a row's modal name the outer row as well, so
     * a table that cannot find that row by key refuses them too.
     *
     * @internal
     *
     * @return list<Action>
     */
    public function outerRowFetchers(): array
    {
        return $this->drawnInRowModal ? $this->recordActionsWithRecordModals() : [];
    }

    /**
     * @param  list<Component>|null  $actions
     * @return list<Action>
     */
    private function recordActionsWithRecordModals(?array $actions = null): array
    {
        $found = [];

        foreach ($actions ?? $this->recordActions as $action) {
            if ($action instanceof ActionGroup) {
                $found = [...$found, ...$this->recordActionsWithRecordModals($action->componentChildren())];
            } elseif ($action instanceof Action) {
                // A nested action fetching its row is found through the same table query.
                $found = [...$found, ...$action->rowRecordFetchers()];
            }
        }

        return $found;
    }

    public function hasDataSource(): bool
    {
        return $this->query !== null || $this->records !== null || $this->dataSource !== null;
    }

    /**
     * The table's query with search and filters applied and sort and pagination excluded: what a
     * select-all-matching bulk action re-resolves at submit time (the app's route rebuilds the
     * table and calls this). A clone, safe to chunkById; null for a records() source, as v5's
     * getFilteredTableQuery. Refuses on a table with checkIfRecordIsSelectableUsing(), whose PHP
     * predicate cannot ride a Builder; use matchingKeys() there.
     *
     * @return Builder<covariant Model>|null
     */
    public function filteredQuery(Request $request): ?Builder
    {
        if ($this->checksIfRecordIsSelectable()) {
            throw new LogicException('This table declares checkIfRecordIsSelectableUsing(), so filteredQuery() refuses to answer: the predicate is PHP and cannot ride an Eloquent builder, so this query would resolve rows the reader had no checkbox to tick. Resolve the selection through matchingKeys(), which applies the same predicate the rows were serialized with.');
        }

        $query = $this->searchedAndFilteredQuery($request);

        return $query === null ? null : $this->cappedSelectionQuery($query);
    }

    /**
     * The selection a bulk handler acts on, as a query: the twin of selectedKeys() for a handler
     * that updates or streams the rows instead of listing their keys. Explicit mode is the claimed
     * keys held to selectedKeys()' gates, so a key outside the search, the filters or the
     * selectability predicate never reaches it. All mode is the filtered query less the
     * exception list, and stays a query however many rows match, bounded by the cap as
     * filteredQuery() is; a table with a selectability predicate resolves through the keys, since
     * the predicate cannot ride a builder. A clone, safe to chunkById; null for a records() or a
     * closure source, which have no query. Its columns' relationships and aggregates are loaded with it, as v5 loads them for a bulk action's records.
     *
     * @return Builder<covariant Model>|null
     */
    public function selectedQuery(Request $request): ?Builder
    {
        if ($this->query === null) {
            return null;
        }

        if ($this->selectionMode($request) !== 'all' || $this->checksIfRecordIsSelectable()) {
            return $this->eagerLoadColumnRelationships($this->applyColumnAggregates($this->constrainToRowKeys($this->requireTabbedQuery($request), $this->selectedKeys($request))));
        }

        $query = $this->cappedSelectionQuery(
            $this->deselectsAllRecordsWhenFiltered()
                ? $this->searchedAndFilteredQuery($request) ?? $this->requireTabbedQuery($request)
                : $this->requireTabbedQuery($request),
        );

        $deselected = $this->envelopeKeys($request, 'deselected');

        return $this->eagerLoadColumnRelationships($deselected === [] ? $query : $this->excludeRowKeys($query, $deselected));
    }

    /**
     * The cap's second enforcement site, since the docs teach filteredQuery() plus chunkById() for
     * large selections. It counts and refuses as well as limiting: v5 applies a bare limit(),
     * which Laravel's lazyById() overwrites (chunkById() honours it), so a limit alone is
     * discarded on one documented iterator. One extra count, only on a capped table.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private function cappedSelectionQuery(Builder $query): Builder
    {
        $cap = $this->getMaxSelectableRecords();

        if ($cap === null) {
            return $query;
        }

        $matching = (clone $query)->toBase()->getCountForPagination();

        if ($matching > $cap) {
            throw new LogicException(sprintf(
                'This query matches %d records and the table caps a selection at %d (maxSelectableRecords). The client refuses the click that would exceed the cap, so a request that gets here bypassed it. Narrow the search or the filters first.',
                $matching,
                $cap,
            ));
        }

        return $query->limit($cap);
    }

    /**
     * Everything inside the table reaches the filtered builder here, so filteredQuery()'s guard
     * bounds only the public call.
     *
     * @return Builder<covariant Model>|null
     */
    #[\Override]
    private function searchedAndFilteredQuery(Request $request, bool $isResolvingRecord = false): ?Builder
    {
        $query = $this->tabbedQuery($request, $isResolvingRecord);

        if ($query === null) {
            return null;
        }

        $state = $this->tableState($request);

        $query = $this->applySearch($query, $this->resolveSearchTerm($state), $this->resolveColumnSearches($state));

        return $this->applyColumnAggregates($this->applyFilters($query, $this->resolveFilters($state)));
    }

    /**
     * Applied once: rows, summaries, matching keys and record neighbours all descend from
     * searchedAndFilteredQuery(). Iterates flatColumns, so an author-hidden column costs no
     * sub-select; a reader-toggled column still does (that state is client-only).
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private function applyColumnAggregates(Builder $query): Builder
    {
        foreach ($this->flatColumns as $column) {
            if ($column->hasRelationshipAggregates()) {
                $query = $column->applyRelationshipAggregates($query);
            }
        }

        return $query;
    }

    /**
     * The reorder mode overrides the order while on, and grouping's clause leads.
     *
     * @param  Builder<covariant Model>  $query
     * @param  array<string, mixed>  $state
     * @return Builder<covariant Model>
     */
    private function orderQuery(Builder $query, array $state): Builder
    {
        $grouping = $this->resolveGrouping($state);

        return $this->applyOrder(
            $this->eagerLoadColumnRelationships($this->eagerLoadGrouping($query, $grouping)),
            $this->isReordering($state)
                ? $this->reorderOrder()
                : $this->groupedOrder($grouping, $this->resolveOrder($state)),
        );
    }

    /**
     * As v5's applyEagerLoading(): a column named through a relationship loads it with the rows,
     * so it is one query for the page rather than one per row. An eager load the query already
     * declares is kept, constraints and all. The walk stops after a MorphTo, whose related model
     * differs per row.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private function eagerLoadColumnRelationships(Builder $query): Builder
    {
        foreach ($this->flatColumns as $column) {
            if ($column instanceof SelectColumn && $column->hasOptionsRelationship()) {
                $query = $column->eagerLoadOptionsRelationship($query);
            }

            $path = $this->relationPathFor($column->key, forOrder: false);

            if ($path === null) {
                continue;
            }

            $segments = [];

            foreach ($path->chain as $index => $relation) {
                $segments[] = $path->segments[$index];

                if ($relation instanceof MorphTo) {
                    break;
                }
            }

            $name = implode('.', $segments);

            if (! array_key_exists($name, $query->getEagerLoads())) {
                $query->with($name);
            }
        }

        return $query;
    }

    /**
     * Every matching record's `_key` across all pages, ignoring sort and pagination: the
     * select-all half of a selection (resolve either mode through selectedKeys()). Use it for a
     * count or a modest set, and chunkById over filteredQuery() for a large one. With
     * checkIfRecordIsSelectableUsing() it applies the same predicate the rows did, loading models
     * lazily, so select-all never reaches a row without a checkbox.
     *
     * @return list<string>
     */
    public function matchingKeys(Request $request): array
    {
        if ($this->records !== null) {
            return $this->selectableRecordKeys();
        }

        if ($this->dataSource !== null) {
            throw new LogicException('This table is fed by a records() closure, which returns one page, so there is no matching set to resolve and the table refuses to offer select-all-matching. Resolve the selection through selectedKeys(), which reads the page or resolveSelectedRecordsUsing().');
        }

        $query = $this->searchedAndFilteredQuery($request);

        if ($query === null) {
            return [];
        }

        if ($this->checksIfRecordIsSelectable()) {
            $keys = [];

            foreach ($this->lazyByRowKey($query) as $model) {
                if (! $this->isRecordSelectable($model)) {
                    continue;
                }

                $keys[] = $this->resolveRowKey($model);
            }

            return $keys;
        }

        return $this->pluckRowKeys($query);
    }

    /**
     * Never consults the request, so no search or applied filter; the active group is
     * defaultGroup() ascending, and rows stay in the order given.
     *
     * @return array{rows: list<array<string, mixed>>, sort: array{column: string, direction: string}|null, group: array<string, mixed>|null, groups: list<array<string, mixed>>, pagination: array<string, mixed>|null, search: string|null, columnSearches: array<string, string>, filters: array<string, mixed>, summaries: list<array{heading: string, values: array<string, mixed>}>}
     */
    private function serializeRecords(): array
    {
        $records = $this->records ?? [];

        $grouping = $this->defaultGroupId === null
            ? null
            : ['group' => $this->groups[$this->defaultGroupId], 'direction' => 'asc'];

        $rows = [];

        foreach ($records as $index => $record) {
            $rows[] = $this->serializeRecordRow($record, $index);
        }

        $pagination = null;

        if ($this->isPaginated()) {
            $pagination = [
                'page' => 1,
                'perPage' => $this->getDefaultPaginationPageOption(),
                'total' => count($records),
                'lastPage' => 1,
            ];

            // Keeps one pagination shape across sources; a single page never draws these controls.
            if ($this->hasExtremePaginationLinks()) {
                $pagination['extremeLinks'] = true;
            }
        }

        if ($grouping !== null && $this->isGroupsOnly()) {
            return [
                'rows' => [],
                'sort' => null,
                'group' => $this->groupState($grouping),
                'groups' => $this->recordGroupsOnlyDescriptors($records, $grouping),
                'pagination' => null,
                'search' => null,
                'columnSearches' => [],
                'filters' => [],
                'summaries' => $this->recordSummaryRows($records),
            ];
        }

        return [
            'rows' => $rows,
            // The rows stay in the order given, so no sort is active (ADR-0011 amendment, round 27).
            'sort' => null,
            'group' => $this->groupState($grouping),
            // A single page, so no run continues.
            'groups' => $grouping !== null && $this->hasSummarizedColumn()
                ? $this->recordGroupSummaries($this->groupDescriptors($records, $grouping, continuesPreviousPage: false), $records, $grouping)
                : $this->groupDescriptors($records, $grouping, continuesPreviousPage: false),
            'pagination' => $pagination,
            'search' => null,
            'columnSearches' => [],
            'filters' => [],
            // Request-blind rows, so unfiltered summaries: the footer never disagrees with the
            // rows. A page row would duplicate the total.
            'summaries' => $this->hasSummarizedColumn() ? $this->recordSummaryRows($records) : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function serializeRecordRow(array $record, int $index): array
    {
        $rawKey = $record['_key'] ?? $index;
        $rowKey = is_scalar($rawKey) ? (string) $rawKey : (string) $index;
        $row = ['_key' => $rowKey];

        foreach ($this->flatColumns as $column) {
            $key = $column->key;
            $row[$key] = $column->serializeCell($column->cellState($record, fn (): mixed => $this->resolveArrayState($record, $key)), $record);
        }

        return $this->withRecordAction($this->withRecordActionState($this->withRecordClasses($this->withSelectable($this->withRecordLinkAttributes($this->withRecordUrl($row, $record, $rowKey), $record), $record), $record), $record, $rowKey), $record);
    }

    /**
     * `_class` carries the resolved string: the closure runs here and Arr::toCssClasses() flattens
     * a conditional array. Omitted when empty.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withRecordClasses(array $row, mixed $record): array
    {
        $classes = $this->resolveRecordClasses($record);

        if ($classes !== null) {
            $row['_class'] = $classes;
        }

        return $row;
    }

    /**
     * `_selectable` travels only as `false`; such a row renders no checkbox, as in v5.
     * `_class` is author text, bound through Vue's escaping `class` binding, so it is not a markup
     * sink.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withSelectable(array $row, mixed $record): array
    {
        if ($this->checkIfRecordIsSelectableUsing === null) {
            return $row;
        }

        if (! $this->isRecordSelectable($record)) {
            $row['_selectable'] = false;
        }

        return $row;
    }

    /**
     * The row's `_hiddenActions`, `_actionUrls` and `_actionProps`, each carried only when not
     * empty, from one walk of the row actions, so each action's visibility (its closures and its
     * authorization) is asked once per row, as v5 asks it once as it draws the row's action.
     *
     * Hidden actions are named by key, not label or position: a label is translatable and
     * non-unique, and a position breaks inside a group; pushRecordActions() proved them unique. A
     * group hidden for the row is named alone; a group that stays names the members it loses, as
     * v5's group asks each entry's visibility as it draws it. A `{key}` a url carries is filled
     * here, since the row key is in hand.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withRecordActionState(array $row, mixed $record, string $rowKey): array
    {
        $state = ['_hiddenActions' => [], '_actionUrls' => [], '_actionProps' => []];
        $this->walkRecordActions($this->recordActions, $record, $rowKey, true, $state);

        return [...$row, ...array_filter($state, static fn (array $value): bool => $value !== [])];
    }

    /**
     * @param  array<Action|ActionGroup|Component>  $actions
     * @param  array{_hiddenActions: list<string>, _actionUrls: array<string, string>, _actionProps: array<string, array<string, string|true|array<string, string>>>}  $state
     */
    private function walkRecordActions(array $actions, mixed $record, string $rowKey, bool $namesHidden, array &$state): void
    {
        foreach ($actions as $action) {
            if (! ($action instanceof Action || $action instanceof ActionGroup) || ! $action->isVisible()) {
                continue;
            }

            // Only an action whose visibility reads the row is named hidden, nor are its members.
            $namesItsHidden = $namesHidden && $action->hasRecordVisibility();
            $key = $action->keyValue();

            if (! $action->isVisibleForRecord($record)) {
                if ($namesItsHidden && $key !== null) {
                    $state['_hiddenActions'][] = $key;
                }

                continue;
            }

            if ($action instanceof ActionGroup) {
                $this->walkRecordActions($action->componentChildren(), $record, $rowKey, $namesItsHidden, $state);

                continue;
            }

            if ($key === null) {
                continue;
            }

            if ($action->resolvesUrlPerRow()) {
                $state['_actionUrls'][$key] = str_replace('{key}', self::encodeRowKey($rowKey), $action->urlForRecord($record));
            }

            $chrome = $action->resolvesChromePerRow() ? $action->chromeForRecord($record) : [];

            // Refused for this row at mount: the click asks the row's mount pass, which answers v5's toast.
            if ($action->authorizationLeftForRow() && $action->mountsForRefusal() && $action->refusedUnderNotificationForRecord($record) !== null) {
                $chrome = [...$chrome, 'record' => PlaceholderScope::KEY_PLACEHOLDER, 'opensAfterMount' => true];
            }

            if ($chrome !== []) {
                $state['_actionProps'][(string) $key] = $chrome;
            }
        }
    }

    /**
     * Only when recordUrl() resolves to a string for this row.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withRecordUrl(array $row, mixed $record, string $rowKey): array
    {
        if ($this->recordUrl === null) {
            return $row;
        }

        $url = $this->evaluate($this->recordUrl, ['record' => $record]);

        if (is_string($url)) {
            // Checked again on the resolved value: registration saw only a literal.
            PlaceholderScope::Row->assert($url);

            $row['_url'] = str_replace('{key}', self::encodeRowKey($rowKey), $url);
        }

        return $row;
    }

    /**
     * Encoded as the renderer's encodeURIComponent would, since cell urls, edit endpoints and row
     * actions substitute {key} client side; rawurlencode differs on five sub-delimiters.
     */
    private static function encodeRowKey(string $key): string
    {
        return str_replace(
            ['%21', '%2A', '%27', '%28', '%29'],
            ['!', '*', "'", '(', ')'],
            rawurlencode($key),
        );
    }

    /**
     * @return array{rows: list<array<string, mixed>>, sort: array{column: string, direction: string}|null, group: array<string, mixed>|null, groups: list<array<string, mixed>>, pagination: array<string, mixed>|null, search: string|null, columnSearches: array<string, string>, filters: array<string, mixed>, summaries: list<array{heading: string, values: array<string, mixed>}>}
     */
    private function serializeQuery(Request $request): array
    {
        // The filtered builder is shared with filteredQuery(), so rendering and select-all apply
        // search and filters through one applier.
        $this->assertPathColumnsAreQueryable();

        $query = $this->searchedAndFilteredQuery($request);

        if ($query === null) {
            throw new InvalidArgumentException('A table needs a data source: call query() or records().');
        }

        $state = $this->tableState($request);

        $search = $this->resolveSearchTerm($state);
        $columnSearches = $this->resolveColumnSearches($state);
        $filters = $this->resolveFilters($state);

        // The applier drops whatever order the base query carried before stating the table's own;
        // a table with no order leaves it alone. The wire's sort state is resolved separately,
        // since an order may be an expression. While reordering, the sequence column orders the
        // rows and the reader's sort is not applied, as in v5, and the wire's `sort` is null;
        // unlike v5, the key tiebreaker still follows, so tied rows stay stable.
        $reordering = $this->isReordering($state);

        $sort = $reordering ? null : $this->resolveSort($state);

        // Grouping leads, so the reader's sort orders within groups. As in v5, no grouping while
        // reordering.
        $grouping = $this->resolveGrouping($state);
        $this->assertGroupsSummarizable();

        // One summary row per group across the filtered set: no records, page or sort, as v5
        // ignores them too.
        if ($grouping !== null && $this->isGroupsOnly()) {
            return [
                'rows' => [],
                'sort' => null,
                'group' => $this->groupState($grouping),
                'groups' => $this->groupsOnlyDescriptors($query, $grouping),
                'pagination' => null,
                'search' => $search,
                'columnSearches' => $columnSearches,
                'filters' => $filters,
                'summaries' => $this->querySummaryRows($query, 1, 0, hasPages: false),
            ];
        }

        $query = $this->orderQuery($query, $state);

        // Cloned before paginating: paginate() mutates the instance, which would summarize only
        // this page.
        $summaryQuery = clone $query;

        // No pagination, no clamps: v5 likewise uses get() instead of a paginator.
        $pageName = $this->pageParameterName();
        $previousCursor = null;
        $nextCursor = null;

        if ($this->isPaginated()) {
            $pageOption = $this->resolvePageOption($state);
            $page = $this->resolvePage($state);

            // As in v5, `'all'` counts the filtered total first, for the paginator's `total:`.
            $total = $pageOption === self::ALL_PAGES
                ? (clone $query)->toBase()->getCountForPagination()
                : null;

            $perPage = $this->pageSizeFor($pageOption, $total ?? 0);

            $mode = $this->getPaginationMode();

            // Neither mode counts: the wire carries what v5's pager reads (first page, more pages,
            // the cursors).
            if ($mode === PaginationMode::Cursor) {
                // A hand-edited cursor that decodes but names no order column throws from
                // Cursor::parameter(); it falls back to the first page rather than a 500.
                try {
                    $paginator = (clone $query)->cursorPaginate($perPage, ['*'], $pageName, $this->resolveCursor($state));
                } catch (UnexpectedValueException) {
                    $paginator = (clone $query)->cursorPaginate($perPage, ['*'], $pageName, '');
                }

                $items = array_values($paginator->items());
                $currentPage = 1;
                $hasPages = false;
                $hasMorePages = $paginator->hasMorePages();
                $previousCursor = $paginator->previousCursor();
                $nextCursor = $paginator->nextCursor();

                $pagination = array_filter([
                    'perPage' => $pageOption,
                    'total' => $this->selectionTotal($query),
                    'pageOptions' => $this->resolvedPaginationPageOptions(),
                    'previousCursor' => $previousCursor?->encode(),
                    'nextCursor' => $nextCursor?->encode(),
                ], static fn (mixed $value): bool => $value !== null);
            } elseif ($mode === PaginationMode::Simple) {
                $paginator = (clone $query)->simplePaginate($perPage, ['*'], $pageName, $page);

                // Past the end there is no count to clamp to; the first page is the one known to
                // exist.
                if ($page > 1 && $paginator->isEmpty()) {
                    $paginator = (clone $query)->simplePaginate($perPage, ['*'], $pageName, 1);
                }

                $items = array_values($paginator->items());
                $currentPage = $paginator->currentPage();
                $hasPages = $paginator->hasPages();
                $hasMorePages = $paginator->hasMorePages();

                $pagination = array_filter([
                    'page' => $currentPage,
                    'perPage' => $pageOption,
                    'total' => $this->selectionTotal($query),
                    'pageOptions' => $this->resolvedPaginationPageOptions(),
                    'hasMorePages' => $hasMorePages ?: null,
                ], static fn (mixed $value): bool => $value !== null);
            } else {
                $paginator = $query->paginate(perPage: $perPage, pageName: $pageName, page: $page, total: $total);

                if ($page > $paginator->lastPage()) {
                    $paginator = $query->paginate(perPage: $perPage, pageName: $pageName, page: $paginator->lastPage(), total: $total);
                }

                $items = array_values($paginator->items());
                $currentPage = $paginator->currentPage();
                $hasPages = $paginator->hasPages();
                $hasMorePages = $paginator->hasMorePages();

                $pagination = $this->countedPagination($paginator, $pageOption);
            }
        } else {
            $items = array_values($query->get()->all());
            $currentPage = 1;
            $perPage = 0;
            $hasPages = false;
            $hasMorePages = false;
            $pagination = null;
        }

        $rows = array_map($this->serializeModelRow(...), $items);

        // A group split at the page boundary is marked as continued, for one single-row read of the
        // row before this page.
        $continues = false;

        if ($grouping !== null && ($currentPage > 1 || $previousCursor !== null)) {
            // A cursor page reads the row before it off its own cursor.
            $previous = $previousCursor !== null
                ? ((clone $summaryQuery)->cursorPaginate(1, ['*'], $pageName, $previousCursor)->items()[0] ?? null)
                : (clone $summaryQuery)->skip(($currentPage - 1) * $perPage - 1)->first();

            $continues = $previous !== null
                && $items !== []
                && $grouping['group']->resolveKey($previous) === $grouping['group']->resolveKey($items[0]);
        }

        $groups = $this->groupDescriptors($items, $grouping, $continues);

        // One grouped read, shared by both per-group consumers.
        $keyedGroups = $grouping !== null && $groups !== [] && ($this->hasSummarizedColumn() || $this->selectsGroupsAcrossPages())
            ? $this->keyedGroups($summaryQuery, $grouping)
            : null;

        // The trailing run keeps its summary only if its group ends on this page, as in v5, for one
        // read of the next row.
        if ($grouping !== null && $keyedGroups !== null && $this->hasSummarizedColumn()) {
            $lastEndsHere = true;

            if ($hasMorePages) {
                // Peeks at the next page's first row, by cursor where there is one.
                $next = $nextCursor !== null
                    ? ((clone $summaryQuery)->cursorPaginate(1, ['*'], $pageName, $nextCursor)->items()[0] ?? null)
                    : (clone $summaryQuery)->skip($currentPage * $perPage)->first();

                $lastEndsHere = $next === null || $grouping['group']->resolveKey($next) !== $groups[count($groups) - 1]['key'];
            }

            $groups = $this->queryGroupSummaries($groups, $summaryQuery, $grouping, $lastEndsHere, $keyedGroups);
        }

        // The group checkbox covers the whole group across pages, as in v5, unless
        // selectCurrentPageOnly().
        if ($grouping !== null && $keyedGroups !== null && $this->selectsGroupsAcrossPages()) {
            $groups = $this->withGroupSelectionKeys($groups, $summaryQuery, $grouping, $keyedGroups);
        }

        return [
            'rows' => $rows,
            'sort' => $sort,
            'group' => $this->groupState($grouping),
            'groups' => $groups,
            'pagination' => $pagination,
            'search' => $search,
            'columnSearches' => $columnSearches,
            'filters' => $filters,
            // $query carries the search, filters and sort, so the summaries aggregate exactly
            // these rows.
            'summaries' => $this->hasSummarizedColumn()
                ? $this->querySummaryRows($summaryQuery, $currentPage, $perPage, $hasPages)
                : [],
        ];
    }

    /**
     * A withheld table reports the reader's sort, search, filters, column searches and grouping
     * (so the chrome paints the arriving state) and no records. The builder is never touched, so
     * no author closure runs.
     *
     * @return array{rows: list<array<string, mixed>>, sort: array{column: string, direction: string}|null, group: array<string, mixed>|null, groups: list<array<string, mixed>>, pagination: array<string, mixed>|null, search: string|null, columnSearches: array<string, string>, filters: array<string, mixed>, summaries: list<array{heading: string, values: array<string, mixed>}>}
     */
    private function serializeWithheldQuery(Request $request): array
    {
        // A records() closure is withheld the same way; its paths are its own, so there is no
        // model to check.
        if ($this->dataSource === null) {
            $this->assertPathColumnsAreQueryable();
        }

        if ($this->query === null && $this->dataSource === null) {
            throw new InvalidArgumentException('A table needs a data source: call query() or records().');
        }

        $state = $this->tableState($request);

        $search = $this->resolveSearchTerm($state);
        $columnSearches = $this->resolveColumnSearches($state);
        $filters = $this->resolveFilters($state);
        $grouping = $this->resolveGrouping($state);
        $this->assertGroupsSummarizable();

        $unsorted = $this->isReordering($state) || ($grouping !== null && $this->isGroupsOnly());

        return [
            'rows' => [],
            'sort' => $unsorted ? null : $this->resolveSort($state),
            'group' => $this->groupState($grouping),
            'groups' => [],
            'pagination' => null,
            'search' => $search,
            'columnSearches' => $columnSearches,
            'filters' => $filters,
            'summaries' => [],
        ];
    }

    /**
     * A records() closure's page: the state is resolved and bounded as on the query path, and the
     * closure applies it. What it returns picks the pager, as in v5: LengthAwarePaginator numbered,
     * Paginator previous/next, CursorPaginator cursor, plain rows one page. Summaries and groups
     * were refused at build.
     *
     * @return array{rows: list<array<string, mixed>>, sort: array{column: string, direction: string}|null, group: array<string, mixed>|null, groups: list<array<string, mixed>>, pagination: array<string, mixed>|null, search: string|null, columnSearches: array<string, string>, filters: array<string, mixed>, summaries: list<array{heading: string, values: array<string, mixed>}>}
     */
    private function serializeDataSource(Request $request): array
    {
        $source = $this->resolveDataSource($request);
        $result = $source['result'];

        $rows = [];

        foreach ($this->keyedDataSourceRows($this->dataSourceItems($result)) as $record) {
            $rows[] = $record instanceof Model
                ? $this->serializeModelRow($record)
                : $this->serializeRecordRow($record, count($rows));
        }

        return [
            'rows' => $rows,
            'sort' => $source['sort'],
            'group' => null,
            'groups' => [],
            'pagination' => $this->dataSourcePagination($result, $source['pageOption']),
            'search' => $source['search'],
            'columnSearches' => $source['columnSearches'],
            'filters' => $source['filters'],
            'summaries' => [],
        ];
    }

    /**
     * Runs the closure with the resolved state under v5's eight names, shared by the render and by
     * selection. Divergences: the sort is the resolved one (a declared default included), since
     * the header shows it active; `filters` holds only applied filters in their field-keyed URL
     * shape; `page` is the opaque cursor under paginationMode(Cursor).
     *
     * @return ResolvedDataSource
     */
    #[\Override]
    private function resolveDataSource(Request $request): array
    {
        // Once per request, keyed by the request (a table can outlive it), so a handler resolving
        // and then reconciling asks a remote source once.
        $this->resolvedDataSources ??= new WeakMap;

        return $this->resolvedDataSources[$request] ??= $this->runDataSource($request);
    }

    /**
     * @return ResolvedDataSource
     */
    private function runDataSource(Request $request): array
    {
        $state = $this->tableState($request);

        $search = $this->resolveSearchTerm($state);
        $columnSearches = $this->resolveColumnSearches($state);
        $filters = $this->resolveFilters($state);
        $sort = $this->resolveSort($state);

        $paginated = $this->isPaginated();
        $mode = $paginated ? $this->getPaginationMode() : PaginationMode::Default;
        $pageOption = $paginated ? $this->resolvePageOption($state) : null;

        $filterState = [];

        foreach ($this->filters as $filter) {
            if (array_key_exists($filter->name(), $filters)) {
                $filterState[$filter->name()] = $filter->wireValue($filters[$filter->name()]);
            }
        }

        $run = fn (int|string $page): mixed => $this->evaluate($this->dataSource, [
            'columnSearches' => $columnSearches,
            'filters' => $filterState,
            'page' => $page,
            'recordsPerPage' => $pageOption,
            'search' => $search,
            'sort' => [$sort['column'] ?? null, $sort['direction'] ?? null],
            'sortColumn' => $sort['column'] ?? null,
            'sortDirection' => $sort['direction'] ?? null,
            'activeTab' => $this->activeTabKey($state),
        ]);

        if ($mode === PaginationMode::Cursor) {
            $cursor = $this->resolveCursor($state);

            // Only Laravel's own cursor failure falls back to the first page; an
            // UnexpectedValueException the closure raises reaches the reader as the error it is.
            try {
                $result = $this->dataSourceResult($run($cursor), $mode);
            } catch (UnexpectedValueException $exception) {
                if ($cursor === '' || ! str_ends_with(str_replace('\\', '/', $exception->getFile()), 'Pagination/Cursor.php')) {
                    throw $exception;
                }

                $result = $this->dataSourceResult($run(''), $mode);
            }
        } else {
            $page = $this->resolvePage($state);
            $result = $this->dataSourceResult($run($page), $mode);

            // Past the end: the last page for a counted pager, the first for a simple one.
            if ($result instanceof LengthAwarePaginator && $page > $result->lastPage()) {
                $result = $this->dataSourceResult($run($result->lastPage()), $mode);
            } elseif ($result instanceof Paginator && ! $result instanceof LengthAwarePaginator && $page > 1 && $result->isEmpty()) {
                $result = $this->dataSourceResult($run(1), $mode);
            }
        }

        return [
            'result' => $result,
            'sort' => $sort,
            'search' => $search,
            'columnSearches' => $columnSearches,
            'filters' => $filters,
            'pageOption' => $pageOption,
        ];
    }

    /**
     * Refuses a pager the reader could not use: a page on a table without a pager, a cursor page
     * read as a number, a mode the closure did not answer in, or extreme links without a last
     * page.
     *
     * @return LengthAwarePaginator<array-key, mixed>|Paginator<array-key, mixed>|CursorPaginator<array-key, mixed>|Collection<array-key, mixed>
     */
    private function dataSourceResult(mixed $result, PaginationMode $mode): LengthAwarePaginator|Paginator|CursorPaginator|Collection
    {
        if (is_array($result)) {
            $result = collect($result);
        }

        if (! $result instanceof Collection && ! $result instanceof Paginator && ! $result instanceof CursorPaginator) {
            throw new InvalidArgumentException(sprintf(
                'The records() closure of table "%s" returned %s. It returns rows (an array or a Collection of arrays or models) or a page (a LengthAwarePaginator, a Paginator, or a CursorPaginator under paginationMode(Cursor)).',
                $this->id,
                get_debug_type($result),
            ));
        }

        $refusal = match (true) {
            $result instanceof Collection => $mode === PaginationMode::Default ? null : sprintf('declares paginationMode(%s) and its closure returned plain rows, which are one page. Return a %s', $mode->name, $mode === PaginationMode::Cursor ? 'CursorPaginator' : 'Paginator'),
            ! $this->isPaginated() => sprintf('calls paginated(false) and its closure returned a %s: no pager is drawn, so the reader could never leave this page. Return the rows, or paginate the table', class_basename($result)),
            $result instanceof CursorPaginator => $mode === PaginationMode::Cursor ? null : 'reads its page key as a page number and its closure returned a CursorPaginator, which pages by an opaque token. Declare paginationMode(PaginationMode::Cursor) so the table hands the closure its cursor',
            $mode === PaginationMode::Cursor => sprintf('declares paginationMode(Cursor), so it hands the closure an opaque cursor, and the closure returned a %s. Return a CursorPaginator', class_basename($result)),
            $result instanceof LengthAwarePaginator => $mode === PaginationMode::Simple ? 'declares paginationMode(Simple) and its closure returned a LengthAwarePaginator, which counts its rows. Return a simple Paginator, or drop the mode' : null,
            $this->hasExtremePaginationLinks() => 'calls extremePaginationLinks() and its closure returned a simple Paginator: jump-to-last needs a last page, which only a LengthAwarePaginator counts',
            default => null,
        };

        if ($refusal !== null) {
            throw new LogicException(sprintf('The table "%s" %s.', $this->id, $refusal));
        }

        return $result;
    }

    /**
     * Keyed by a row's own `_key`, else its key in the result, so a forPage() slice keeps its
     * place, as v5 keys them (v5's reserved name is `__key`).
     *
     * @param  LengthAwarePaginator<array-key, mixed>|Paginator<array-key, mixed>|CursorPaginator<array-key, mixed>|Collection<array-key, mixed>  $result
     * @return array<array-key, array<string, mixed>|Model>
     */
    #[\Override]
    private function dataSourceItems(LengthAwarePaginator|Paginator|CursorPaginator|Collection $result): array
    {
        $items = $result instanceof Collection ? $result->all() : $result->items();

        foreach ($items as $record) {
            if (! is_array($record) && ! $record instanceof Model) {
                throw new InvalidArgumentException(sprintf(
                    'The records() closure of table "%s" returned a row of type %s. Each row is an array of column data or an Eloquent model.',
                    $this->id,
                    get_debug_type($record),
                ));
            }
        }

        /** @var array<array-key, array<string, mixed>|Model> $items */
        return $items;
    }

    /**
     * A row's own scalar `_key`, else its key in the result; a later duplicate replaces an earlier
     * one. One rule for the render and for selection.
     *
     * @param  array<array-key, array<string, mixed>|Model>  $items
     * @return array<string, array<string, mixed>|Model>
     */
    #[\Override]
    private function keyedDataSourceRows(array $items): array
    {
        $rows = [];

        foreach ($items as $key => $record) {
            $rowKey = $this->dataSourceRowKey($record, $key);

            if (is_array($record)) {
                $record['_key'] = $rowKey;
            }

            $rows[$rowKey] = $record;
        }

        /** @var array<string, array<string, mixed>|Model> $rows */
        return $rows;
    }

    /**
     * @param  array<string, mixed>|Model  $record
     */
    private function dataSourceRowKey(array|Model $record, int|string $key): string
    {
        if ($record instanceof Model) {
            return $this->resolveRowKey($record);
        }

        $own = $record['_key'] ?? null;

        return is_scalar($own) ? (string) $own : (string) $key;
    }

    /**
     * In the three shapes the query path emits.
     *
     * @param  LengthAwarePaginator<array-key, mixed>|Paginator<array-key, mixed>|CursorPaginator<array-key, mixed>|Collection<array-key, mixed>  $result
     * @return array<string, mixed>|null
     */
    private function dataSourcePagination(LengthAwarePaginator|Paginator|CursorPaginator|Collection $result, int|string|null $pageOption): ?array
    {
        // Plain rows are every row, and v5 draws a pager only for a paginator; a block here would
        // paint "Showing 1 to 5 of 12" above twelve rows.
        if ($pageOption === null || $result instanceof Collection) {
            return null;
        }

        if ($result instanceof CursorPaginator) {
            return array_filter([
                'perPage' => $pageOption,
                'pageOptions' => $this->resolvedPaginationPageOptions(),
                'previousCursor' => $result->previousCursor()?->encode(),
                'nextCursor' => $result->nextCursor()?->encode(),
            ], static fn (mixed $value): bool => $value !== null);
        }

        if (! $result instanceof LengthAwarePaginator) {
            return array_filter([
                'page' => $result->currentPage(),
                'perPage' => $pageOption,
                'pageOptions' => $this->resolvedPaginationPageOptions(),
                'hasMorePages' => $result->hasMorePages() ?: null,
            ], static fn (mixed $value): bool => $value !== null);
        }

        return $this->countedPagination($result, $pageOption);
    }

    /**
     * The counted block of a page of a query or of a data source. The selected option travels, so
     * `'all'` survives the round trip, and the extreme links are pager chrome riding the block.
     *
     * @param  LengthAwarePaginator<covariant array-key, covariant mixed>  $paginator
     * @return array<string, mixed>
     */
    private function countedPagination(LengthAwarePaginator $paginator, int|string $pageOption): array
    {
        $pagination = [
            'page' => $paginator->currentPage(),
            'perPage' => $pageOption,
            'total' => $paginator->total(),
            'lastPage' => $paginator->lastPage(),
            'pageOptions' => $this->resolvedPaginationPageOptions(),
        ];

        if ($this->hasExtremePaginationLinks()) {
            $pagination['extremeLinks'] = true;
        }

        return $pagination;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeModelRow(Model $model): array
    {
        $rowKey = $this->resolveRowKey($model);
        $row = ['_key' => $rowKey];

        foreach ($this->flatColumns as $column) {
            $key = $column->key;
            $row[$key] = $column->serializeCell($column->cellState($model, fn (): mixed => $this->resolveRecordState($model, $key)), $model);
        }

        return $this->withRecordLabel($this->withRecordAction($this->withRecordActionState($this->withRecordClasses($this->withSelectable($this->withRecordLinkAttributes($this->withRecordUrl($row, $model, $rowKey), $model), $model), $model), $model, $rowKey), $model), $model);
    }

    /**
     * A row's name as `_label` for a ModalTableSelect: what it writes into its field on a pick, so
     * the collapsed field reads right without a round trip. Elsewhere `_label` is the record title.
     *
     * @internal
     */
    public function recordLabelUsing(?Closure $callback): static
    {
        $this->recordLabelUsing = $callback;

        return $this;
    }

    /**
     * Marks this table as a ModalTableSelect's, so a refusal can name the field.
     *
     * @internal
     */
    public function forModalTableSelect(string $name): static
    {
        $this->modalTableSelectName = $name;

        return $this;
    }

    public function modalTableSelectName(): ?string
    {
        return $this->modalTableSelectName;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withRecordLabel(array $row, Model $record): array
    {
        // A row link over a blank cell is named by the record's title, which a table that names one sends for every row.
        $label = match (true) {
            $this->recordLabelUsing !== null => ($this->recordLabelUsing)($record),
            isset($row['_url']) || $this->hasCustomRecordTitle() || $this->getRecordTitleAttribute() !== null => $this->getRecordTitle($record),
            default => null,
        };

        if (is_string($label)) {
            $row['_label'] = $label;
        }

        return $row;
    }

    /**
     * Actions live in props rather than children, so the page's reactive-action search is handed
     * them here, beside the regions' nodes.
     *
     * @return list<Component>
     */
    #[\Override]
    public function actionSearchChildren(): array
    {
        return [...$this->recordActions, ...$this->toolbarActions, ...$this->headerActions, ...$this->emptyStateActions, ...$this->slotComponents()];
    }

    /**
     * Record and toolbar alike, groups included.
     *
     * @return list<Select>
     */
    private function actionSchemaSelects(): array
    {
        return $this->selectFieldsIn($this->actionSchemaChildren());
    }

    /** @return list<Component> */
    private function actionSchemaChildren(): array
    {
        return self::visibleActions([...$this->recordActions, ...$this->toolbarActions, ...$this->headerActions, ...$this->pageHeaderActions]);
    }

    /**
     * The actions a reader can reach, through groups, so a hidden action's select is never served:
     * its modal never opens.
     *
     * @param  list<Component>  $actions
     * @return list<Component>
     */
    private static function visibleActions(array $actions): array
    {
        $visible = [];

        foreach ($actions as $action) {
            if (! $action->isVisible()) {
                continue;
            }

            if ($action instanceof ActionGroup) {
                $visible = [...$visible, ...self::visibleActions($action->componentChildren())];

                continue;
            }

            $visible[] = $action;
        }

        return $visible;
    }

    /**
     * For async-search selects without an explicit optionsUrl. Resource::getTable() calls this.
     *
     * @param  callable(string): string  $urlFor
     */
    public function prepareAsyncOptionUrls(callable $urlFor): static
    {
        $this->asyncOptionsUrlFor = Closure::fromCallable($urlFor);
        $this->injectAsyncOptionUrls($this->actionSchemaChildren(), $urlFor);

        // A lazy relationship filter needs an endpoint as a lazy select does, and so does a
        // query builder's searchable record picker.
        foreach ($this->filters as $filter) {
            if ($filter instanceof SelectFilter && $filter->hasAsyncSearch()) {
                $filter->injectOptionsUrl($urlFor($filter->name()));
            }

            foreach (self::searchablePickers($filter) as $field => $constraint) {
                $constraint->injectOptionsUrl($urlFor($field));
            }
        }

        return $this;
    }

    /**
     * Null falls through to the selects, then 404s. Either answers searchResults() against the
     * table's model: a lazy relationship filter by its name, a searchable record picker by
     * `filter.ruleBuilder.constraint`.
     */
    public function findAsyncFilter(string $name): SelectFilter|RelationshipConstraint|null
    {
        foreach ($this->filters as $filter) {
            if ($filter instanceof SelectFilter && $filter->name() === $name && $filter->hasAsyncSearch()) {
                return $filter;
            }

            $picker = self::searchablePickers($filter)[$name] ?? null;

            if ($picker !== null) {
                return $picker;
            }
        }

        return null;
    }

    /**
     * A filter's searchable record pickers, keyed by the options route field naming each.
     *
     * @return array<string, RelationshipConstraint>
     */
    private static function searchablePickers(BaseFilter $filter): array
    {
        $pickers = [];

        foreach ($filter->ruleBuilders() as $ruleBuilder) {
            foreach ($ruleBuilder->declaredConstraints() as $constraint) {
                if ($constraint instanceof RelationshipConstraint && $constraint->hasAsyncSearch()) {
                    $pickers["{$filter->name()}.{$ruleBuilder->filterStateName()}.{$constraint->name()}"] = $constraint;
                }
            }
        }

        return $pickers;
    }

    /** Null makes the route 404. The field receives the table's model first. */
    public function findAsyncSelect(string $name, ?FormState $state = null): Select|ModalTableSelect|null
    {
        if ($this->query !== null) {
            foreach ($this->actionSchemaSelects() as $select) {
                $select->resolveUsingModel($this->query->getModel()::class);
            }
        }

        $withoutRowVisibility = array_filter(
            self::visibleActions([...$this->recordActions, ...$this->toolbarActions, ...$this->headerActions, ...$this->pageHeaderActions]),
            static fn (Component $action): bool => ! ($action instanceof Action && ($action->hasRecordVisibility() || $action->hiddenWithItsGroup() || $action->isDisabledPerRow())),
        );

        $actions = array_values($withoutRowVisibility);

        if ($state !== null) {
            foreach ($actions as $action) {
                $action->applyReactiveContext(ReactiveContext::forSearch(null, $state));
            }
        }

        return $this->answerableAsyncSelect($actions, $name);
    }

    public function findRecordAction(string $key): ?Action
    {
        return $this->findRecordActionIn($this->recordActions, $key);
    }

    /**
     * A hidden action, or one in a hidden group, is not found, as its modal would refuse to open.
     *
     * @param  list<Component>  $actions
     */
    private function findRecordActionIn(array $actions, string $key): ?Action
    {
        foreach ($actions as $action) {
            if (! $action->isVisible()) {
                continue;
            }

            if ($action instanceof ActionGroup) {
                $found = $this->findRecordActionIn($action->componentChildren(), $key);

                if ($found !== null) {
                    return $found;
                }

                continue;
            }

            if ($action instanceof Action && $action->keyValue() === $key) {
                return $action;
            }
        }

        return null;
    }

    /**
     * Whether the row actions that send to this url with this method all refuse the record: hidden
     * or disabled for it, or inside a group hidden for it, as v5's mountAction() refuses them. A
     * url no row action sends to answers false, leaving its route to the policy (ADR-0162).
     *
     * `$alsoDrawn` are actions drawn elsewhere for the record, a record page's header actions: the
     * write passes when any action targeting it, in either set, draws visible and enabled.
     *
     * `$url` may list several spellings of the route, a row's template and a record page's own url.
     *
     * @param  string|list<string>  $url
     * @param  array<Component>  $alsoDrawn
     */
    public function refusesRowWrite(string|array $url, string $method, mixed $record, array $alsoDrawn = []): bool
    {
        return $this->refusesRow(static fn (Action $action): bool => in_array($action->propValue('action'), (array) $url, true) && ($action->propValue('method') ?? 'post') === strtolower($method), $record, $alsoDrawn);
    }

    /**
     * Whether the header and toolbar actions that send to this url with this method all refuse the
     * reader: hidden (alone or by a hidden group), disabled, or refused by authorize(), as v5's
     * mountAction() refuses such an action (isDisabled() counts isHidden()). A write route answers
     * it with 403, as a row's does (decision D10, ADR-0162 amendment); a url no such action sends
     * to answers false, leaving its route to the policy.
     *
     * @param  string|list<string>  $url
     */
    public function refusesUnauthorizedWrite(string|array $url, string $method): bool
    {
        $allowed = [];
        $draws = static fn (Action|ActionGroup $node): bool => $node->isVisible();

        foreach (self::walkActions([...$this->headerActions, ...$this->toolbarActions], $draws) as $action => $groupsDraw) {
            if (in_array($action->propValue('action'), (array) $url, true) && ($action->propValue('method') ?? 'post') === strtolower($method)) {
                $allowed[] = $groupsDraw && $draws($action) && ! $action->isDisabled() && $action->isAuthorized();
            }
        }

        return $allowed !== [] && ! in_array(true, $allowed, true);
    }

    /**
     * v5's `?tableAction=` and `?tableActionRecord=` (`InteractsWithActions::$defaultTableAction`):
     * a row action with a modal opened for a record from the address, as a global search result
     * links to it. The page's own table only (no query string identifier). Nothing for an unknown
     * action, a record the table does not return, an action hidden or disabled for it, or one with
     * no modal or confirmation, which a crafted link would otherwise run, as v5 refuses.
     *
     * @return array{action: string, row: array<string, mixed>}|null
     */
    private function mountedRecordActionProp(Request $request): ?array
    {
        $key = $request->query('tableAction');
        $recordKey = $request->query('tableActionRecord');

        if (! is_string($key) || ! is_string($recordKey) || $this->getQueryStringIdentifier() !== null) {
            return null;
        }

        $action = $this->findRecordAction($key);
        $record = $action === null ? null : $this->findRecord($recordKey, $request);

        if ($action === null || $record === null) {
            return null;
        }

        // v5 mounts with the link's arguments as given, merged over the declared ones (ADR-0168
        // amendment 3); sealed to the action's request, so the reader cannot change them after.
        $arguments = self::linkArguments($request);

        if ($arguments === false) {
            return null;
        }

        $linked = is_array($arguments) && $arguments !== [];
        $declared = $action->hasArguments() ? $action->getArguments() : null;

        // v5 merges them before it asks anything of the mounted action, so its own closures read them.
        if ($linked) {
            $action->mergeArguments($arguments);
        }

        try {
            if (! $action->isVisible() || ! $action->isVisibleForRecord($record) || ! $action->groupsAllow($record) || $action->isDisabledForRecord($record)) {
                return null;
            }

            if (($refusal = $action->refusedUnderNotificationForRecord($record)) !== null) {
                $action->sendUnauthorizedNotification($refusal);

                return null;
            }

            if ($action->componentChildren() === [] && $action->slotComponents() === [] && ! $action->isConfirmationRequired()) {
                return null;
            }

            $sealed = $linked ? $action->sealArguments($action->getArguments()) : null;

            return ['action' => $key, 'row' => $this->serializeModelRow($record), ...($sealed === null ? [] : ['arguments' => $sealed, 'node' => $this->mountedActionNode($action, $record)])];
        } finally {
            $action->arguments($declared);
        }
    }

    /**
     * The address's `tableActionArguments`: null when it names none, false when they are not a map
     * of names to values the wire can carry (a list, a scalar, bytes that are not UTF-8).
     *
     * @return array<string, mixed>|false|null
     */
    private static function linkArguments(Request $request): array|false|null
    {
        $arguments = $request->query('tableActionArguments');

        if ($arguments !== null && (! is_array($arguments) || array_any(array_keys($arguments), static fn (int|string $name): bool => is_int($name)) || json_encode($arguments) === false)) {
            return false;
        }

        /** @var array<string, mixed>|null $arguments */
        return $arguments;
    }

    /**
     * The link's arguments when the address opened this row action for this record, for its mount
     * pass to read as the opening did (v5 mounts the action with them, `InteractsWithActions.php:
     * 622-623`); none otherwise.
     *
     * @internal
     *
     * @return array<string, mixed>
     */
    public function linkedArgumentsFor(Action $action, Model $record, Request $request): array
    {
        $arguments = self::linkArguments($request);

        $key = $action->keyValue();

        if (! is_array($arguments) || $key === null || $this->getQueryStringIdentifier() !== null || $request->query('tableAction') !== $key || $request->query('tableActionRecord') !== $this->resolveRowKey($record) || $this->findRecordAction($key) !== $action) {
            return [];
        }

        return $arguments;
    }

    /**
     * The linked action drawn for its record with the link's arguments, so its heading, description
     * and fill read them as v5's mounted action does; every other row keeps the table's node.
     *
     * @return array<string, mixed>
     */
    private function mountedActionNode(Action $action, Model $record): array
    {
        $action->record($record);

        try {
            return $action->toNode();
        } finally {
            $action->record(null);
        }
    }

    /**
     * The action drawn visible and enabled that sends to this url with this method, among the row
     * actions (for `$record`), the header and toolbar actions and `$alsoDrawn`: the one whose
     * lifecycle hooks a route Oriel owns runs. Null when none draws.
     *
     * @param  string|list<string>  $url
     * @param  array<Component>  $alsoDrawn
     */
    public function drawnActionFor(string|array $url, string $method, mixed $record = null, array $alsoDrawn = []): ?Action
    {
        $sets = [[$this->recordActions, true], [$alsoDrawn, $record !== null], [[...$this->headerActions, ...$this->toolbarActions], false]];

        foreach ($sets as [$actions, $forRow]) {
            $draws = static fn (Action|ActionGroup $node): bool => $node->isVisible() && (! $forRow || $node->isVisibleForRecord($record));

            foreach (self::walkActions($actions, $draws) as $action => $groupsDraw) {
                if ($groupsDraw && $draws($action) && in_array($action->propValue('action'), (array) $url, true) && ($action->propValue('method') ?? 'post') === strtolower($method) && ! ($forRow ? $action->isDisabledForRecord($record) : $action->isDisabled())) {
                    return $action;
                }
            }
        }

        return null;
    }

    /**
     * Every Action under `$actions`, groups entered, keyed to whether each group around it draws.
     * A group is asked only while the groups above it draw, so nothing under a hidden group is
     * asked. The caller asks the action itself with the same `$draws`: it alone knows which of its
     * own targets it asks, and an action it never targets stays unasked.
     *
     * @param  array<Component>  $actions
     * @param  Closure(Action|ActionGroup): bool  $draws
     * @return Generator<Action, bool>
     */
    private static function walkActions(array $actions, Closure $draws): Generator
    {
        $walk = static function (array $nodes, bool $drawn) use (&$walk, $draws): Generator {
            foreach ($nodes as $node) {
                if ($node instanceof ActionGroup) {
                    yield from $walk($node->componentChildren(), $drawn && $draws($node));
                } elseif ($node instanceof Action) {
                    yield $node => $drawn;
                }
            }
        };

        return $walk($actions, true);
    }

    /** The prefill read's twin: refused when every action prefilling from this path draws hidden or disabled for the row. */
    public function refusesRowPrefill(string $path, string $key, mixed $record): bool
    {
        return $this->refusesRow(static fn (Action $action): bool => $action->prefillsFrom($path, $key), $record);
    }

    /**
     * @param  Closure(Action): bool  $targets
     * @param  array<Component>  $alsoDrawn
     */
    private function refusesRow(Closure $targets, mixed $record, array $alsoDrawn = []): bool
    {
        $allowed = [];
        $draws = static fn (Action|ActionGroup $node): bool => $node->isVisible() && $node->isVisibleForRecord($record);

        foreach (self::walkActions([...$this->recordActions, ...$alsoDrawn], $draws) as $action => $groupsDraw) {
            if ($targets($action)) {
                $allowed[] = $groupsDraw && $draws($action) && ! $action->isDisabledForRecord($record) && $action->refusedUnderNotificationForRecord($record) === null;
            }
        }

        return $allowed !== [] && ! in_array(true, $allowed, true);
    }

    /** Whether a row action carries this key, hidden or not. */
    public function declaresRecordAction(string $key): bool
    {
        $walk = static function (array $actions) use (&$walk, $key): bool {
            foreach ($actions as $action) {
                if ($action instanceof ActionGroup && $walk($action->componentChildren())) {
                    return true;
                }

                if ($action instanceof Action && $action->keyValue() === $key) {
                    return true;
                }
            }

            return false;
        };

        return $walk($this->recordActions);
    }

    /**
     * A row action's own select searched against the row, resolved through this table's query as
     * its modal is drawn: null for an unknown action, a key the query does not return, or a row
     * the action is hidden on, so a forged or foreign row 404s as the modal would refuse to open.
     *
     * @return list<array{value: mixed, label: mixed}>|array{table: array<string, mixed>}|null
     */
    public function searchRowOptions(string $actionKey, ?string $row, string $field, string $search, ?FormState $state = null, bool $labels = false): ?array
    {
        $action = $row === null ? null : $this->findRecordAction($actionKey);

        if ($action === null) {
            return null;
        }

        $record = $this->findRecord($row, request());

        if ($record === null || ($action->hasRecordVisibility() && ! $action->isVisibleForRecord($record)) || ! $action->groupsAllow($record) || $action->isDisabledForRecord($record) || $action->refusedUnderNotificationForRecord($record) !== null) {
            return null;
        }

        foreach ($action->componentChildren() as $child) {
            $child->applyReactiveContext(ReactiveContext::forSearch($record, $state));
        }

        $select = $this->findRowAsyncSelect($actionKey, $field);

        if ($select === null) {
            return null;
        }

        // A posted search's select already holds its context, an item's bound to its row.
        if ($state === null) {
            $select->applyReactiveContext(ReactiveContext::recordOnly($record));
        }

        return $select->answerOptions($search, $labels);
    }

    public function findRowAsyncSelect(string $actionKey, string $field): Select|ModalTableSelect|null
    {
        $action = $this->findRecordAction($actionKey);

        if ($action === null) {
            return null;
        }

        if ($this->query !== null) {
            foreach ($this->relationshipFieldsIn($action->componentChildren()) as $relationshipField) {
                $relationshipField->resolveUsingModel($this->query->getModel()::class);
            }
        }

        return $this->answerableAsyncSelect($action->componentChildren(), $field);
    }

    /**
     * Once a row action's record is resolved for its modal, points its async
     * selects at that row: the initial injection in prepareAsyncOptionUrls() ran before any row
     * was drawn and could not. An action with no key is never withheld for a record (see
     * assertRecordVisibilityIsAddressable()), so it never reaches here.
     */
    public function bindRowAsyncOptionUrls(Action $action, Model $record): void
    {
        $urlFor = $this->asyncOptionsUrlFor;

        if ($urlFor === null) {
            return;
        }

        $key = $action->keyValue();

        if ($key === null) {
            return;
        }

        $query = '?'.http_build_query(['action' => $key, 'row' => $this->resolveRowKey($record)]);

        $this->injectAsyncOptionUrls($action->componentChildren(), $urlFor, $query, override: true);
    }

    // The page and page-size clamps: part of the security boundary, so they stay on the spine.

    /**
     * Floored at 1 and capped at a billion. The cap is a guard: a page past PHP_INT_MAX overflows
     * the paginator's offset into a float and 500s; the last-page clamp then brings it down.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
     */
    private function resolvePage(array $state): int
    {
        $raw = $state['page'] ?? null;

        return min(self::MAX_PAGE, max(1, is_scalar($raw) ? (int) $raw : 1));
    }

    /**
     * A count-skipping mode still counts for a selectable table, since select-all-matching is sized
     * by it, as in v5.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function selectionTotal(Builder $query): ?int
    {
        if (! $this->isSelectionEnabled() || $this->selectsCurrentPageOnly()) {
            return null;
        }

        return (clone $query)->toBase()->getCountForPagination();
    }

    /**
     * Always a string: a null lets Laravel's resolver look up the cursor as a literal key (never
     * finding `tasks[page]`), and the clamp must not re-read the bad token. An empty string is the
     * first page.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
     */
    private function resolveCursor(array $state): string
    {
        $raw = $state['page'] ?? null;

        return is_string($raw) ? $raw : '';
    }

    /**
     * A declared option, else the default. The option rather than a row count, since `'all'` needs
     * the filtered total.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
     * @return int|'all'
     */
    private function resolvePageOption(array $state): int|string
    {
        $raw = $state['per_page'] ?? null;

        if ($raw === self::ALL_PAGES) {
            return in_array(self::ALL_PAGES, $this->resolvedPaginationPageOptions(), true)
                ? self::ALL_PAGES
                : $this->getDefaultPaginationPageOption();
        }

        $requested = is_scalar($raw) ? (int) $raw : 0;

        return in_array($requested, $this->resolvedPaginationPageOptions(), true) ? $requested : $this->getDefaultPaginationPageOption();
    }

    /** Floored at 1: `'all'` on an empty table is zero, and lastPage() would divide by it. */
    private function pageSizeFor(int|string $option, int $total): int
    {
        return $option === self::ALL_PAGES ? max(1, $total) : max(1, (int) $option);
    }
}
