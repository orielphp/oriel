<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\Layout\Component as LayoutComponent;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanBeStriped;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanGroupRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanPaginateRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanReorderRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanSearchRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanSortRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasColumnManager;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasColumns;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasEditableColumns;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasEmptyState;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasFilterLayout;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasFilters;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasHeader;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasQuery;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasQueryStringIdentifier;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasRecordActions;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasRecordClasses;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasRecordKey;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasRecordNavigation;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasRecordUrl;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasSavedViews;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasSelection;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasSummaries;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasToolbarActions;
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
use Oriel\Oriel\Schema\Support\PlaceholderScope;
use UnexpectedValueException;
use WeakMap;

/**
 * A table node (ADR-0011). It is a v1 leaf: it carries no children, slots, or
 * key, and it computes its props (columns, rows, sort, pagination, empty state)
 * at serialization time through resolveProps(), so a table serializes the same
 * whether it is the tree root or nested inside a container.
 *
 * Two data sources are supported. query() is dynamic: at serialization the
 * table reads the current request, applies the whitelisted sort and the
 * pagination bounds, and serializes a page of records. records() is static: it
 * serializes the given rows on a single page, which is what powers the fixtures
 * and any table whose data is already in hand.
 *
 * The serializer owns the security boundary (ADR-0011 D3): a row carries only
 * the declared column keys plus the reserved `_key`, sorting is confined to
 * columns marked sortable(), and the page and page size are bounded.
 *
 * The fluent configuration is composed from Filament-style capability concerns
 * (columns, filters, record actions, sorting, search, pagination, empty state,
 * and the data source). This class keeps the serialization spine that weaves
 * their output into the canonical node and owns the ADR-0011 D3 boundary.
 *
 * @phpstan-type ResolvedDataSource array{result: LengthAwarePaginator<array-key, mixed>|Paginator<array-key, mixed>|CursorPaginator<array-key, mixed>|Collection<array-key, mixed>, sort: array{column: string, direction: 'asc'|'desc'}|null, search: string|null, columnSearches: array<string, string>, filters: array<string, mixed>, pageOption: int|string|null}
 */
final class Table extends Component implements DefersLoading
{
    use CanBeStriped;
    use CanDeferLoading;
    use CanGroupRecords;
    use CanPaginateRecords;
    use CanPoll;
    use CanReorderRecords;
    use CanSearchRecords;
    use CanSortRecords;
    use FindsSelectFields;
    use HasColumnManager;
    use HasColumns;
    use HasEditableColumns;
    use HasEmptyState;
    use HasFilterLayout;
    use HasFilters;
    use HasHeader;
    use HasQuery;
    use HasQueryStringIdentifier;
    use HasRecordActions;
    use HasRecordClasses;
    use HasRecordKey;
    use HasRecordNavigation;
    use HasRecordUrl;
    use HasSavedViews;
    use HasSelection;
    use HasSummaries;
    use HasToolbarActions;
    use ReconcilesSelection;
    use ResolvesRecordPaths;
    use ResolvesSelection;

    /**
     * The state families that describe a WINDOW over the set rather than the set
     * itself, and so never ride a record url (ADR-0075 D2). `page` is already
     * outside the saved-view capture; `per_page` is listed because it is inside
     * it and belongs to the same category.
     *
     * @var list<string>
     */
    private const array WINDOW_PARAMETERS = ['page', 'per_page'];

    /** The page-number cap resolvePage() applies; see its docblock. */
    private const int MAX_PAGE = 1_000_000_000;

    /** @var WeakMap<Request, ResolvedDataSource>|null */
    private ?WeakMap $resolvedDataSources = null;

    private string $id = '';

    /**
     * The id is required. It is an optional parameter only to stay signature
     * compatible with the base make(), and a missing id fails fast.
     */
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

    protected function type(): string
    {
        return 'table';
    }

    /**
     * A table is addressed by its id, which make() already requires.
     */
    public function deferredLoadingKey(): string
    {
        return $this->id;
    }

    /**
     * v5's `wire:init`: the follow-up fires on load, never on the viewport
     * (ADR-0099 D5).
     */
    protected function deferredLoadingTrigger(): DeferTrigger
    {
        return DeferTrigger::Load;
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        if ($this->columns === []) {
            throw new InvalidArgumentException('A table requires at least one column.');
        }

        // Re-run at serialization as well as in columns(), because a column is
        // an object the author may still be holding: chaining ->toggleable() on
        // it after handing it to columns() would otherwise slip past the
        // construction guard. Idempotent, and cheap enough to be worth closing.
        $this->guardLayoutColumns();
        $this->guardStriping();
        $this->guardRecordActionsPosition();
        $this->assertGroupsOnlyRendersSomething();
        $this->assertDefaultPageOptionIsOffered();
        $this->assertPaginationModeIsDrawable();
        $this->assertClosureSourceIsServable();
        $this->assertSelectionResolverHasASource();
        $this->assertBaseFiltersHaveQueries();

        // Refused rather than silently answered no. hasReorderableColumns()
        // already reports false in columns-layout mode, but an author who wrote
        // reorderableColumns() asked for something this mode cannot give, and
        // ADR-0034 L1 is explicit that the mode switches features OFF: saying so
        // is the difference between a documented consequence and a mystery.
        if ($this->hasColumnsLayout() && (bool) $this->evaluate($this->reorderableColumns)) {
            throw new InvalidArgumentException(
                'This table calls reorderableColumns() and declares layout columns: columns-layout mode initialises no column manager, so there is no header grip to drag. Drop one or the other.',
            );
        }

        // Refused for the same reason and in the same style as the line above.
        // v5 DOES group in its content-grid branch, and its group header there is
        // a bare <div> emitted as a direct child of the `role="list"` container,
        // a sibling of the `role="listitem"` records (index.blade.php:1128 inside
        // the list opened at :1063, v5.7.6) — which is an aria-required-children
        // violation, so reproducing it literally is not open to us. Doing it
        // CORRECTLY means a heading plus a nested list per group, which is a
        // second rendering of the whole feature rather than a flag, so it is
        // filed with its size and refused here rather than silently ignored.
        if ($this->hasColumnsLayout() && $this->hasGroups()) {
            throw new InvalidArgumentException(
                'This table declares groups() and layout columns: columns-layout mode renders a list of records rather than a table body, so there is no row to put a group header between. Drop one or the other.',
            );
        }

        // jsonPath() is consumed only on the query branch (ResolvesRecordPaths):
        // it declares that a dot path's head is a JSON-cast attribute so the
        // path can compile to SQL. A records() array source has no model and no
        // SQL to compile against, so the flag would otherwise be a silent no-op.
        // Checked here rather than in jsonPath() itself, because records() may
        // be called on the table before or after jsonPath() on the column, and
        // only serialization sees both setters regardless of order.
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

        // Relationship selects inside action schemas resolve against the
        // table's query model (ADR-0031 D6), exactly as prepareFilters() hands
        // the model to relationship filters. A records() table offers no
        // model, so such a field fails loudly inside its own resolution.
        if ($this->query !== null) {
            foreach ($this->actionSchemaSelects() as $select) {
                $select->resolveUsingModel($this->query->getModel()::class);
            }
        }

        // Every declared pair, not only the primary: a tiebreaker naming a column
        // the table does not declare would order by something the reader cannot
        // see, and would reach the database as a plain identifier.
        foreach ($this->declaredSortColumns() as $column) {
            if (! $this->hasColumn($column)) {
                throw new InvalidArgumentException(sprintf('The default sort column "%s" is not a declared column.', $column));
            }
        }

        $this->assertSelectionSupportsBulkActions();
        $this->assertReorderIsComplete();
        $this->assertSavedViewsAreComplete();

        // A records() table's data is the author's own code, already run by the
        // time content() returned (ADR-0099), so deferring it would withhold no
        // work: an inert control, refused.
        if ($this->records !== null && $this->isLoadingDeferred()) {
            throw new InvalidArgumentException(sprintf(
                'The table "%s" calls deferLoading() and is fed by records(): its records were built before the page serialized, so deferring them saves nothing. Feed it with query() or drop deferLoading().',
                $this->id,
            ));
        }

        $state = match (true) {
            $this->records !== null => $this->serializeRecords(),
            $this->isWithheld() => $this->serializeWithheldQuery(request()),
            $this->dataSource !== null => $this->serializeDataSource(request()),
            default => $this->serializeQuery(request()),
        };

        $props = [
            'id' => $this->id,
            // The DECLARED tree, containers and all: this is the one consumer
            // that renders the shape the author wrote rather than the flattened
            // child list every lookup uses (ADR-0034 L2).
            // ADR-0082: the author's own hidden()/visible() condition takes a
            // column out of the TREE as well as out of the flattened list every
            // other capability reads, so the reader is never offered a header,
            // a manager entry or a search input for a column this request does
            // not have. A container keeps its place and drops its own hidden
            // children, which is why the filter recurses rather than running
            // over the top level alone.
            'columns' => array_values(array_map(
                static fn (Column|LayoutComponent $column): array => $column->toArray(),
                array_filter(
                    $this->columns,
                    static fn (Column|LayoutComponent $column): bool => ! $column instanceof Column || ! $column->isHidden(),
                ),
            )),
        ];

        // The query string identity (ADR-0037 T1), omitted when unset so an
        // unnamespaced table's node stays byte-identical. Its presence is what
        // tells the client to namespace its writes; its absence is what keeps
        // every table shipped before this reading and writing bare keys.
        if ($this->queryStringIdentifier !== null) {
            $props['queryStringIdentifier'] = $this->queryStringIdentifier;
        }

        // The header region (ADR-0044 H1): heading, description, and the action
        // row that reads as the heading's own controls, drawn above the toolbar
        // and outside the row model. Emitted here so the wire reads in v5's own
        // DOM order, and omitted key by key so a table declaring no header
        // stays byte identical.
        $props = [...$props, ...$this->headerProps()];

        // Columns-layout mode (ADR-0034 L1). A second rendering mode rather than
        // an additive shape, so the renderer is told once at table level and
        // switches its whole body render, exactly as v5's hasColumnsLayout
        // switches which branch of index.blade.php runs.
        if ($this->hasColumnsLayout()) {
            $props['columnsLayout'] = true;
        }

        if ($this->hasReorderableColumns()) {
            $props['reorderableColumns'] = true;
        }

        // ADR-0082: the manager's own chrome, on a table that draws one. A
        // table with no toggleable column has no manager for any of it to
        // reach, so the block is gated on the same condition its strings are.
        if ($this->hasToggleableColumn()) {
            $columnManager = $this->columnManagerProps();

            if ($columnManager !== []) {
                $props['columnManager'] = $columnManager;
            }
        }

        if ($this->hasSearchableColumn()) {
            $search = ['enabled' => true];

            if ($state['search'] !== null) {
                $search['value'] = $state['search'];
            }

            // ADR-0082: the two timing levers ride the search object rather than
            // the top level, because they are meaningless without it and this
            // keeps one gate for the whole family.
            $search += $this->searchTimingProps();

            $props['search'] = $search;
        }

        // Per-column search terms (ADR-0051 D6) seed the renderer's own input
        // rows independently of the GLOBAL gate above: a column that is
        // individually searchable but not globally so still needs its applied
        // term to reach the wire even when no `search` prop exists at all.
        if ($state['columnSearches'] !== []) {
            $props['columnSearches'] = $state['columnSearches'];
        }

        if ($this->filters !== []) {
            // Relationship-backed options resolve before serialization
            // (ADR-0030 D4); the query path already did so inside
            // resolveFilters, and a records() table fails loudly here.
            $this->prepareFilters();

            $props['filters'] = array_map(
                function (BaseFilter $filter) use ($state): array {
                    $wire = $filter->toArray();
                    $indicators = [];

                    // The applied value rides FIELD-KEYED for every filter type
                    // (ADR-0051 D1), so the client's URL writer needs no per-type
                    // knowledge to write `filter[name][field]=value` back. An
                    // applied value that reduces to no fields carries nothing,
                    // which keeps canonical minimisation.
                    if (array_key_exists($filter->name(), $state['filters'])) {
                        $applied = $state['filters'][$filter->name()];
                        $value = $filter->wireValue($applied);

                        if ($value !== []) {
                            $wire['value'] = $value;
                        }

                        // The edit-value guarantee on a LAZY filter (ADR-0061 V5):
                        // its options did not ride the node, so the applied value's
                        // own pair travels or nothing can name it. Resolved here
                        // rather than in toArray(), which runs before the applied
                        // value is known.
                        if ($filter instanceof SelectFilter && ($pairs = $filter->selectedOptions($applied)) !== []) {
                            $wire['selectedOptions'] = $pairs;
                        }

                        // The server writes every chip (ADR-0097 D2), from the
                        // same applied value, so a chip can never describe a
                        // state the rows are not in. Emitted even under
                        // hiddenFilterIndicators(), because the trigger's badge
                        // counts them and that flag hides only the row.
                        $indicators = $filter->indicators($applied);
                    } elseif ($filter->appliesWhenAbsent()) {
                        // A filter that applies while absent (a schema filter's
                        // closure can impose a default range) is asked for its
                        // chips too, as v5 asks every filter; one that does
                        // nothing while absent is not, because its chip would
                        // describe nothing the rows are in.
                        $indicators = $filter->indicators(null);
                    }

                    if ($indicators !== []) {
                        $wire['indicators'] = array_map(static fn (Indicator $indicator): array => $indicator->toArray(), $indicators);
                    }

                    return $wire;
                },
                $this->filters,
            );

            // Deferred application is the default (ADR-0030 D5); the wire
            // carries the opt-out so the omitted state reads deferred.
            if (! $this->isDeferredFilters()) {
                $props['liveFilters'] = true;
            }
        }

        if ($this->recordActions !== []) {
            $visibleRecordActions = array_values(array_filter(
                $this->recordActions,
                static fn (Action|ActionGroup $action): bool => $action->isVisible(),
            ));

            if ($visibleRecordActions !== []) {
                $props['recordActions'] = array_map(
                    static fn (Action|ActionGroup $action): array => $action->toNode(),
                    $visibleRecordActions,
                );

                // ADR-0071's `RecordActionsPosition`, minimised against THE
                // MODE'S OWN DEFAULT rather than against one constant, because
                // v5's default is mode-derived too: a classic table trails its
                // actions and a columns-layout row puts them after the content.
                // So the prop appears only when an author moved them, and no
                // existing table fixture gains a key.
                $position = $this->getRecordActionsPosition();

                if ($position !== $this->defaultRecordActionsPosition()) {
                    $props['recordActionsPosition'] = $position->value;
                }

                // The alignment rides the same minimisation, against a default
                // that is derived from the POSITION rather than from the mode.
                // So a table that never calls the setter gains no key, and one
                // that only moves its actions still gains no alignment key,
                // because moving them already changes what the default is.
                $alignment = $this->getRecordActionsAlignment();

                if ($alignment !== $this->defaultRecordActionsAlignment()) {
                    $props['recordActionsAlignment'] = $alignment->value;
                }
            }
        }

        // The toolbar actions (ADR-0019): a mix of plain actions, bulk actions,
        // and groups, serialized in document order like recordActions. The
        // renderer tells a bulk-action node from an action node by its type and
        // injects the selection column when it finds a bulk one.
        if ($this->toolbarActions !== []) {
            $visibleToolbarActions = array_values(array_filter(
                $this->toolbarActions,
                static fn (Action|ActionGroup $action): bool => $action->isVisible(),
            ));

            if ($visibleToolbarActions !== []) {
                $props['toolbarActions'] = array_map(
                    static fn (Action|ActionGroup $action): array => $action->toNode(),
                    $visibleToolbarActions,
                );
            }
        }

        // Selection (ADR-0040 S1, T2). `selectable` only rides the wire when no
        // bulk action already makes the checkbox column inferable client side,
        // which is what keeps every table fixture shipped before this byte
        // identical.
        $props = [...$props, ...$this->selectionProps(), ...$this->filterSelectionProps(), ...$this->filterLayoutProps()];

        // ADR-0094, beside the layout block because that is where the filters'
        // other non-string chrome already rides. Both keys are omitted at their
        // defaults, so a table that never called a setter stays byte identical.
        if ($this->filters !== []) {
            $props = [...$props, ...$this->filterChromeOverrides()['props']];
        }

        // The reorder endpoint and mode (ADR-0055 D4, D5). Emitted only when the
        // author declared BOTH a sequence column and a URL, so a table that never
        // asked for reordering stays byte identical and the client draws no
        // toggle. assertReorderIsComplete() above has already refused half a
        // declaration, so reaching here with one is impossible.
        $props = [...$props, ...$this->reorderProps($this->tableState(request()))];

        // Saved views (ADR-0069). The RAW request slice is passed beside the
        // expanded one, because "which families did the reader override" and
        // "which of the view's families drifted" are both questions about the
        // difference between the two, and only tableState() knows the expanded
        // side.
        $props = [...$props, ...$this->savedViewProps(
            $this->tableState(request()),
            $this->rawTableState(request()),
        )];

        // The survivors of the selection a bulk action just submitted (ADR-0026
        // D4, executed). Present only on the render that follows a handler
        // which called reconcileSelection(), and present even when empty,
        // because presence is the instruction to replace.
        $props = [...$props, ...$this->reconciledSelectionProps()];

        // Evaluated once, table level, with no record: an ordinary additive
        // prop, not part of the reserved row-level _key/_url pair (ADR-0017 D5).
        if ((bool) $this->evaluate($this->openRecordUrlInNewTab)) {
            $props['recordUrlOpensInNewTab'] = true;
        }

        // Striping (ADR-0071). The same shape as the flag above and for the same
        // reason: it is a table-level decision resolved once, and the per-record
        // question is recordClasses().
        if ($this->isStriped()) {
            $props['striped'] = true;
        }

        if ($state['rows'] !== []) {
            $props['rows'] = $state['rows'];
        }

        // The footer summary region (ADR-0034 S4a): a table-level block of rows
        // keyed by column, so hiding or reordering a column moves its summary
        // client side with no server involvement, exactly as the ADR-0025
        // manager already does for cells. Omitted entirely when no column
        // declares a summarizer, so every pre-ADR-0034 table stays byte
        // identical.
        if ($state['summaries'] !== []) {
            $props['summaries'] = $state['summaries'];
        }

        if ($state['sort'] !== null) {
            $props['sort'] = $state['sort'];
        }

        // Grouping (ADR-0058). Three keys, each omitted when it says nothing, so
        // every pre-ADR-0058 table stays byte identical:
        //
        //  - `groupOptions`, the selector's choices, present whenever the table
        //    declares groups and the settings are not hidden;
        //  - `group`, the ACTIVE grouping, shaped like `sort` because it answers
        //    the same question, and carrying the collapse flags because only one
        //    group is ever active so they cannot vary per descriptor;
        //  - `groups`, this page's runs (D1), one descriptor per contiguous run.
        $groupOptions = $this->groupOptions();

        if ($groupOptions !== []) {
            $props['groupOptions'] = $groupOptions;

            if ($this->hidesGroupingDirection()) {
                $props['groupDirectionHidden'] = true;
            }
        }

        if ($state['group'] !== null) {
            $props['group'] = $state['group'];

            // groupsOnly() (ADR-0098), emitted only while a group is ACTIVE,
            // because that is the only state in which it changes anything: the
            // client draws each descriptor's summary row and no record, header,
            // pager, sort control or checkbox.
            if ($this->isGroupsOnly()) {
                $props['groupsOnly'] = true;
            }
        }

        if ($state['groups'] !== []) {
            $props['groups'] = $state['groups'];
        }

        // ADR-0071 D2's elected wire answer for `paginated(false)`: OMIT the
        // block, which is canonical minimisation rather than a new flag. This
        // was the one table-body prop emitted unconditionally.
        if ($state['pagination'] !== null) {
            $props['pagination'] = $state['pagination'];
        }

        // The empty state heading is a node owned translatable default
        // (ADR-0014): always present, the author's value when set and the
        // localized default otherwise. The optional description stays minimized.
        // Both resolve any closure at serialization (ADR-0017 D2) before either
        // check runs.
        $emptyStateHeading = $this->evaluate($this->emptyStateHeading);
        $props['emptyStateHeading'] = $emptyStateHeading ?? $this->chrome('tables.empty_heading');

        $emptyStateDescription = $this->evaluate($this->emptyStateDescription);

        if ($emptyStateDescription !== null) {
            $props['emptyStateDescription'] = $emptyStateDescription;
        }

        // ADR-0082. The icon is a curated registry NAME, and the actions are
        // ordinary Action nodes serialized exactly as the header's are, so an
        // empty state offering "New project" is the same node the toolbar draws.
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

        // Live loading (ADR-0094), on the same shared concern Chart and Stat
        // carry and with no new wire vocabulary: the table reloads its REGION,
        // which is why `Envelope::guardPollPlacement()` — which keys on the prop
        // rather than on the node type — already refuses a polling table that
        // sits outside one, with no code added here.
        //
        // SUPPRESSED WHILE REORDERING, which is v5's own rule at
        // `tables/resources/views/index.blade.php:899` (`(! $isReordering) &&
        // ($pollingInterval = ...)`). A poll landing mid-drag would replace the
        // rows under the reader's hand; the suppression lives here rather than
        // in the concern, which has to stay node-agnostic for its two widgets.
        //
        // And withheld while the records are, so a deferred table's poll starts
        // after its records arrive rather than racing its own first fetch.
        if (! $this->isWithheld() && ! $this->isReordering($this->tableState(request()))) {
            $props = [...$props, ...$this->pollProps()];
        }

        return $props;
    }

    /**
     * The node owned chrome strings, resolved through trans() at serialization
     * and always present per active feature (ADR-0014, ADR-0020). Only the
     * strings a feature actually renders are emitted: the per page label and the
     * pagination controls (previous, next, the more pages announcement, and the
     * record summary) are the chrome a plain table always shows, search rides a
     * searchable column, the filter and chip strings ride declared filters, the
     * filtered empty copy rides either, the actions header rides record actions,
     * and the selection chrome including the bulk actions label rides a bulk
     * action. The renderer keeps English literals only as tolerance fallbacks for
     * a missing key.
     *
     * @return array<string, string>
     */
    private function translations(): array
    {
        $translations = [];

        // The six pagination strings are unconditional on a table that has a
        // pagination bar and absent on one that does not (ADR-0071 amendment).
        // They were unconditional outright until `paginated(false)` shipped, and
        // making them ride the bar costs no existing fixture a key: every table
        // in the repository paginates, so the only table that loses them is one
        // that asked for no bar to put them on.
        if ($this->isPaginated()) {
            $translations = [
                'perPage' => $this->chrome('tables.per_page'),
                'perPageAll' => $this->chrome('tables.per_page_all'),
                'paginationPrevious' => $this->chrome('tables.pagination_previous'),
                'paginationNext' => $this->chrome('tables.pagination_next'),
                'paginationMore' => $this->chrome('tables.pagination_more'),
                'paginationSummary' => $this->chrome('tables.pagination_summary'),
            ];

            // Emitted only with the controls they name (ADR-0071). Unconditional
            // would have been consistent with the six above and would have added
            // a key to every table fixture in the repository, which is a
            // frozen-file change for chrome almost no table asks for.
            if ($this->hasExtremePaginationLinks()) {
                $translations['paginationFirst'] = $this->chrome('tables.pagination_first');
                $translations['paginationLast'] = $this->chrome('tables.pagination_last');
            }
        }

        if ($this->hasSearchableColumn()) {
            // ADR-0082: an author's searchPlaceholder() REPLACES the localized
            // string rather than sitting beside it, which is the ADR-0014
            // node-owned-default shape the reorder trigger already uses. One
            // string serves the placeholder and the input's accessible name, so
            // the two cannot be set to disagree.
            $translations['search'] = $this->resolvedSearchPlaceholder() ?? $this->chrome('tables.search');
        }

        // Grouping chrome rides a table that declares groups (ADR-0058), so an
        // ungrouped table stays byte identical. The direction strings are the
        // columns-layout sort ones reused rather than duplicated: a direction
        // means the same thing whichever control states it.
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

        if ($this->filters !== []) {
            $translations['filters'] = $this->chrome('tables.filters');
            $translations['filterAny'] = $this->chrome('tables.filter_any');
            $translations['filtersReset'] = $this->chrome('tables.filters_reset');
            $translations['clearFilters'] = $this->chrome('tables.clear_filters');
            $translations['removeFilter'] = $this->chrome('tables.remove_filter');

            // The Apply button rides deferred application only (ADR-0030 D5);
            // a deferFilters(false) table renders no Apply and omits the key.
            if ($this->isDeferredFilters()) {
                $translations['filtersApply'] = $this->chrome('tables.filters_apply');
            }

            // The combobox chrome rides a searchable or async filter only
            // (ADR-0031 D7/D8), reusing the form-side keys, so a table without
            // one stays byte-identical.
            if ($this->hasSearchableFilter()) {
                $translations['filterSearchPrompt'] = $this->chrome('forms.select_search_prompt');
                $translations['filterLoading'] = $this->chrome('forms.select_loading');
                $translations['filterNoResults'] = $this->chrome('forms.select_no_results');
                $translations['filterNoOptions'] = $this->chrome('forms.select_no_options');
            }

            // ADR-0094. A replaced label OVERWRITES its translation key in place
            // rather than riding beside it, which is the ADR-0014 rule the two
            // trigger carriers before this already follow: a custom word is
            // still the node's word, so it needs no second key and the renderer
            // needs no precedence rule.
            $translations = [...$translations, ...$this->filterChromeOverrides()['labels']];
        }

        if ($this->hasSearchableColumn() || $this->filters !== []) {
            $translations['filteredEmptyHeading'] = $this->chrome('tables.filtered_empty_heading');
            $translations['filteredEmptyDescription'] = $this->chrome('tables.filtered_empty_description');
            $translations['filteredEmptyReset'] = $this->chrome('tables.filtered_empty_reset');
        }

        if ($this->recordActions !== []) {
            $translations['actions'] = $this->chrome('tables.actions');
        }

        // Saved views chrome (ADR-0069), gated on the feature so every table
        // shipped before it stays byte identical. The family labels are a MAP
        // rather than server-resolved display text, because the `unresolved` key
        // beside them carries family KEYS: a machine-readable list is what a test
        // can assert and what survives a translation, where a pre-rendered
        // English sentence is neither.
        if ($this->hasSavedViews()) {
            $translations['savedViews'] = $this->chrome('tables.saved_views');
            $translations['savedViewsClear'] = $this->chrome('tables.saved_views_clear');
            $translations['savedViewShared'] = $this->chrome('tables.saved_views_shared');
            $translations['savedViewDefault'] = $this->chrome('tables.saved_views_default');
            $translations['savedViewModified'] = $this->chrome('tables.saved_views_modified');
            $translations['savedViewUnresolved'] = $this->chrome('tables.saved_view_unresolved');
            $translations['savedViewUnknown'] = $this->chrome('tables.saved_view_unknown');

            foreach (SavedView::CAPTURED_PARAMETERS as $family) {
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

        // v5's `filament-tables::table.loading`, announced while the records are
        // withheld (ADR-0099 member 9) and absent on every other response.
        if ($this->isWithheld()) {
            $translations['loading'] = $this->chrome('tables.loading');
        }

        // The footer summary chrome (ADR-0034 S4). The two headings are resolved
        // server side and ride the rows themselves, so these keys exist only for
        // the renderer's own accessible name for the region; a table with no
        // summarizer emits neither and stays byte identical.
        if ($this->hasSummarizedColumn()) {
            $translations['summary'] = $this->chrome('tables.summary');
        }

        // Columns-layout chrome (ADR-0034 L1). The sort control ships only when
        // the mode has something to sort, exactly as v5 gates its own on
        // count($sortableColumns): a layout table with no sortable column emits
        // no sort strings at all. ADR-0034 originally recorded that v5 offers no
        // sort affordance here; it does, and the as-built amendment corrects it.
        if ($this->hasColumnsLayout()) {
            if ($this->hasSortableColumn()) {
                $translations['sortBy'] = $this->chrome('tables.sort_by');
                // ADR-0082, on the same node-owned-default shape as the search
                // placeholder above.
                $translations['sortNone'] = $this->resolvedDefaultSortOptionLabel() ?? $this->chrome('tables.sort_none');
                $translations['sortDirection'] = $this->chrome('tables.sort_direction');
                $translations['sortAscending'] = $this->chrome('tables.sort_ascending');
                $translations['sortDescending'] = $this->chrome('tables.sort_descending');
            }

            if ($this->hasCollapsibleContainer()) {
                $translations['toggleRowDetails'] = $this->chrome('tables.toggle_row_details');
            }
        }

        // The clipboard chrome (ADR-0034 C1b) rides a copyable() column: the copy
        // trigger's accessible name and the honest failure report for an
        // unavailable clipboard. Absent otherwise, so every other table stays
        // byte identical.
        if ($this->hasCopyableColumn()) {
            $translations['copy'] = $this->chrome('tables.copy');
            $translations['copyFailed'] = $this->chrome('tables.copy_failed');
        }

        // The editable-cell chrome (ADR-0033 C1) rides a declared-editable
        // column: the composed accessible name for a control in a table of
        // identical controls, the pending announcement, and the failure toast
        // title. A table with no editable column emits none of it and stays
        // byte-identical.
        if ($this->hasEditableColumn()) {
            $translations['editCell'] = $this->chrome('tables.edit_cell');
            $translations['editSaving'] = $this->chrome('tables.edit_saving');
            $translations['editFailed'] = $this->chrome('tables.edit_failed');
            // editExpired stays table-scoped, and ADR-0035 Part B records why.
            // The expired message is one contract across all three non-visit
            // calls, and the shared bag now carries it for the prefill fetch and
            // the options fetch; moving the cell edit's copy would mutate a
            // frozen fixture and break a shipped translation key for a purely
            // cosmetic gain, so the surface keeps its own string, with the same
            // wording, and the shared pair is the contract from here on.
            $translations['editExpired'] = $this->chrome('tables.edit_expired');
        }

        // The per-row option chrome (ADR-0061 V1), gated on a select that
        // resolves its options per row: a fetched list is briefly absent while it
        // is in flight, and a per-row list can legitimately be empty for one row
        // and full for the next. Both states need a word; a table-wide list
        // reaches neither, so it emits neither and stays byte-identical.
        if ($this->hasPerRecordOptionsColumn()) {
            $translations['editOptionsLoading'] = $this->chrome('tables.edit_options_loading');
            $translations['editOptionsEmpty'] = $this->chrome('tables.edit_options_empty');
        }

        // The searchable cell's own state, and the reason it is a THIRD string
        // rather than a reuse of the empty one above: "this row offers nothing"
        // and "nothing here matches what you typed" are different facts, and a
        // reader who has just typed needs to be told which one they are looking
        // at. The key is the form side's, so one sentence is translated once.
        if ($this->hasSearchableOptionsColumn()) {
            $translations['editOptionsNoResults'] = $this->chrome('forms.select_no_results');
        }

        // The record-reordering chrome (ADR-0055 D6) rides a declared reorder
        // endpoint, so a table that never asked for it emits none of these and
        // stays byte identical. Record-scoped keys of their own, never the
        // ADR-0025 column pair: a row moves on a different axis and :label means
        // a row identity rather than a column heading.
        if ($this->isReorderable()) {
            // The TOGGLE's two labels resolve through the trigger customiser
            // (ADR-0071 D2's amendment) rather than through chrome() directly.
            // They are node-owned translatable defaults (ADR-0014), so an
            // author's label replaces the localized string in place and every
            // other reorder string below stays chrome.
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

        // The column manager chrome (ADR-0025) rides a toggleable column: the
        // dropdown label, its reset action, and the per column toggle aria
        // (interpolated client side with :label, the column's own label).
        if ($this->hasToggleableColumn()) {
            // ADR-0082: an author's columnManagerTriggerAction() label REPLACES
            // the localized string in place, the ADR-0014 node-owned-default
            // shape the reorder trigger already uses, so a custom label needs
            // no wire key of its own.
            $translations['columnManager'] = $this->columnManagerTrigger()['label'];
            $translations['columnManagerReset'] = $this->chrome('tables.column_manager_reset');
            $translations['toggleColumn'] = $this->chrome('tables.toggle_column');

            // ADR-0082's Apply control reuses the DEFERRED FILTERS string
            // rather than minting a second one, which is the same reuse the
            // columns-layout sort control makes of the direction strings:
            // "Apply" means the same thing on both surfaces, and a second key
            // would be a second thing to translate and to keep in step. It
            // rides only the deferred mode, so a table that opted out carries
            // nothing new at all and every shipped fixture stays byte
            // identical.
            if ((bool) $this->evaluate($this->deferColumnManager)) {
                $translations['filtersApply'] ??= $this->chrome('tables.filters_apply');
            }
        }

        // The reorder chrome (ADR-0025 table-level amendment) rides the
        // table-level reorderableColumns() flag, independent of toggling: the
        // header grip aria and the keyboard grab-and-move announcements, spoken
        // through an aria-live region, interpolated client side with the column
        // :label and its :position of :total.
        if ($this->hasReorderableColumns()) {
            $translations['reorderColumn'] = $this->chrome('tables.reorder_column');
            $translations['reorderGrabbed'] = $this->chrome('tables.reorder_grabbed');
            $translations['reorderMoved'] = $this->chrome('tables.reorder_moved');
            $translations['reorderDropped'] = $this->chrome('tables.reorder_dropped');
            $translations['reorderCancelled'] = $this->chrome('tables.reorder_cancelled');
        }

        // The selection chrome rides the SELECTION, not the bulk action
        // (ADR-0040 S1 widens the ADR-0019 D6 gate): a selectable() table with
        // no bulk action still draws checkboxes, a banner, and a count. Every
        // table shipped before this enables selection through a bulk action, so
        // the widened gate emits exactly the same bag it always did. The count
        // template is interpolated client side, since the server cannot see a
        // count that exists only after a client selection.
        if ($this->isSelectionEnabled()) {
            $translations['selectedCount'] = $this->chrome('tables.selected_count');
            $translations['clearSelection'] = $this->chrome('tables.clear_selection');
            $translations['selectRow'] = $this->chrome('tables.select_row');
            $translations['selectPage'] = $this->chrome('tables.select_page');
        }

        // The menu label is the one string that genuinely belongs to the bulk
        // actions rather than to the selection, so it keeps the narrower gate.
        if ($this->hasBulkAction()) {
            $translations['bulkActions'] = $this->chrome('tables.bulk_actions');
        }

        // The select-all-matching cluster (ADR-0022 D6, amended by ADR-0024):
        // the offer and the all-selected banner text. Interpolated client side
        // with :total, the grand total, per the :count precedent. The exit
        // control reuses the single clear-selection label, so the deselect_all
        // string is retired (ADR-0022 amendment 2026-07-18). Selection gated
        // (ADR-0040 S1), and emitted after bulkActions rather than beside its
        // own cluster so the bag a bulk-action table produces stays byte
        // identical, key order included. selectCurrentPageOnly suppresses the
        // OFFER in the renderer rather than the strings, since the banner still
        // reports a count.
        if ($this->isSelectionEnabled()) {
            $translations['selectAllMatching'] = $this->chrome('tables.select_all_matching');
            $translations['allSelected'] = $this->chrome('tables.all_selected');
        }

        // Rides the CAP rather than the selection (ADR-0071), so a table that
        // declared no cap stays byte identical: the string only ever names a
        // limit, and there is nothing to name without one.
        if ($this->isSelectionEnabled() && $this->getMaxSelectableRecords() !== null) {
            $translations['selectionCapReached'] = $this->chrome('tables.selection_cap_reached');
        }

        return $translations;
    }

    /**
     * The table's own query with the current search and filters applied, and the
     * sort and pagination deliberately excluded (ADR-0022 D2). This is the query
     * a "select all matching" bulk action re-resolves at submit time: the app's
     * route rebuilds the same table (through its shared factory) and calls this
     * with the request, whose ride-along query string carries the search and
     * filter state (D1). Returns a chunk-friendly builder so a large result can
     * chunkById rather than materialize, and null for a records() source, which
     * has no query to re-run (mirroring Filament's getFilteredTableQuery). The
     * builder is a clone, so calling this never mutates the stored query.
     *
     * REFUSES on a table that declares checkIfRecordIsSelectableUsing() (the
     * ADR-0041 guard, amending ADR-0040 S2). A PHP predicate cannot ride a
     * Builder, so this query sees rows the reader had no checkbox to tick; S2
     * recorded that as a documented caveat and left the call answering, which
     * put a silently wider set on a write path behind nothing but a doc note.
     * Resolution on such a table goes through matchingKeys(), which applies the
     * predicate; both it and serializeQuery() reach the query through the
     * internal path below, so the guard costs the render nothing.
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
     * The SECOND of the cap's two server-side enforcement sites (ADR-0071's
     * `maxSelectableRecords()`, built by that record's amendment), and the reason
     * the member needed two: `selectedKeys()` is not the only place a selection
     * resolves. `docs/10-tables/05-bulk-actions.md` teaches `filteredQuery()`
     * plus `chunkById()` as THE pattern for a large all-mode action, in
     * preference to `selectedKeys()`, so a cap enforced only there would not
     * bound the very case the cap exists for.
     *
     * IT REFUSES AS WELL AS LIMITING, and the second half is a deliberate
     * divergence from v5 that was MEASURED rather than reasoned. v5 applies a
     * bare `$query->limit($max)` (`Concerns/HasBulkActions.php:308-310`, v5.7.6)
     * and then streams that query with `lazyById($chunkSize)` (`:279`, `:282`).
     * Laravel's `orderedLazyById()` never reads `getLimit()`: it clones and calls
     * `forPageAfterId($chunkSize, ...)`, which OVERWRITES the limit
     * (`Concerns/BuildsQueries.php:320-355` into `Query/Builder.php:3242-3254`).
     * `orderedChunkById()` does honour it (`$remaining = $this->getLimit()`,
     * `:168-181`). So v5's own server cap is silently discarded on its own
     * documented chunk path, and Oriel's docs offer both iterators as
     * equivalents. A count-and-refuse holds whichever one the application
     * reaches for, and a cap a documented iterator throws away is exactly the
     * quietly-missing control this project refuses to ship.
     *
     * The count is one extra query and only on a table that declared a cap.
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
     * The query filteredQuery() guards. Everything inside the table reaches the
     * filtered builder here, so the guard is a boundary on the public call
     * rather than a condition the render has to route around.
     *
     * @return Builder<covariant Model>|null
     */
    private function searchedAndFilteredQuery(Request $request): ?Builder
    {
        if ($this->query === null) {
            return null;
        }

        $state = $this->tableState($request);

        $query = clone $this->query;
        $query = $this->applySearch($query, $this->resolveSearchTerm($state), $this->resolveColumnSearches($state));

        return $this->applyColumnAggregates($this->applyFilters($query, $this->resolveFilters($state)));
    }

    /**
     * The columns' relationship aggregates, folded into the one builder
     * everything downstream reads (ADR-0084).
     *
     * ONE CALL SITE, and that is the finding the row rests on rather than a
     * tidiness preference. v5 applies its aggregates at five separate sites
     * (`tables/src/Concerns/HasRecords.php:45,201,224` and
     * `HasBulkActions.php:319,353`, v5.8.2) because each builds its own query;
     * Oriel's rows, summaries, matching keys and record neighbours all descend
     * from `searchedAndFilteredQuery()`, so folding it in here reaches every one
     * of them — including the ADR-0034 footer, which aggregates over
     * `fromSub($query->toBase(), …)` and therefore sees the alias with no second
     * applier.
     *
     * IT ITERATES `flatColumns`, so a column the author's own `hidden()`
     * condition took away this request costs no sub-select, which is v5's
     * `getVisibleColumns()` gate reached through the ADR-0082 mechanism. A
     * column the READER toggled off still costs one: that state lives in the
     * client by ADR-0025 D4 and the server cannot see it, which is the recorded
     * divergence rather than an oversight.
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
     * The filtered query with the table's resolved ORDER applied and pagination
     * not yet applied: the set a neighbour is drawn from (ADR-0075).
     *
     * The public half of the resolution family stops short of this on purpose
     * (ADR-0022 D2), so this stays internal and the two ordered consumers —
     * `serializeQuery()` for the page the reader sees and `orderedKeys()` for
     * the neighbour they click to — reach it through one applier.
     *
     * @return Builder<covariant Model>|null
     */
    private function orderedFilteredQuery(Request $request): ?Builder
    {
        $query = $this->searchedAndFilteredQuery($request);

        return $query === null
            ? null
            : $this->orderQuery($query, $this->tableState($request));
    }

    /**
     * The ordering composition itself (ADR-0038 O1, ADR-0055 D5, ADR-0058 D3),
     * lifted out of `serializeQuery()` at its second consumer.
     *
     * THE REORDER MODE OVERRIDES THE ORDER while it is on, and grouping's clause
     * leads whatever remains, so a reader navigating under either moves through
     * the order actually on screen rather than a second one computed beside it.
     *
     * @param  Builder<covariant Model>  $query
     * @param  array<string, mixed>  $state
     * @return Builder<covariant Model>
     */
    private function orderQuery(Builder $query, array $state): Builder
    {
        $grouping = $this->resolveGrouping($state);

        return $this->applyOrder(
            $this->eagerLoadGrouping($query, $grouping),
            $this->isReordering($state)
                ? $this->reorderOrder()
                : $this->groupedOrder($grouping, $this->resolveOrder($state)),
        );
    }

    /**
     * The reserved _key values of every record matching the current search and
     * filters, across every page, with sort and pagination ignored (ADR-0022
     * D2). The query path plucks the key column from filteredQuery(); the array
     * path applies the same search and filter logic in memory. This is the keys
     * convenience beside filteredQuery(): use it for a count or a modest set,
     * and chunkById over filteredQuery() for a large one.
     *
     * This answers "everything that matches", which is the SELECT-ALL half of a
     * selection. To resolve a request's selection in either mode, call
     * `selectedKeys()` (ADR-0050 D1), which reaches this for the all-mode
     * branch and holds an explicit list to the same three gates.
     *
     * THE SELECTABILITY GUARANTEE (ADR-0040 S2). When the table declares
     * checkIfRecordIsSelectableUsing(), this applies the same predicate the row
     * serializer applied, so a mode=all bulk action can never reach a record
     * the reader had no checkbox to tick. Render equals resolution, which is
     * the property ADR-0022 established for search and filters, extended to
     * selectability. The predicate is PHP rather than SQL, so the query path
     * loads models instead of plucking keys; lazyById keeps that memory bounded
     * rather than materializing the whole matching set.
     *
     * filteredQuery() cannot know about this. It returns a raw Builder so a large
     * set can stream, and a PHP predicate cannot ride a Builder; a route
     * resolving a selection on a table with a predicate has to come through
     * here, which is now enforced rather than documented (the ADR-0041 guard).
     *
     * Divergence from v5, recorded: v5 does not filter its select-all query at
     * all. It DISABLES deselect tracking whenever a predicate exists
     * (`canTrackDeselectedRecords()` returns false, verified at v5.6.7) and
     * eagerly materializes the selectable keys instead, so the two features
     * never meet. Oriel keeps both.
     *
     * @return list<string>
     */
    public function matchingKeys(Request $request): array
    {
        if ($this->records !== null) {
            return $this->matchingRecordKeys($request);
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
     * The array-source twin of the query path in matchingKeys() (ADR-0022 D2):
     * the same in-memory search and filter matchers the concerns own, returning
     * the reserved _key of each matching row in document order.
     *
     * @return list<string>
     */
    private function matchingRecordKeys(Request $request): array
    {
        $records = $this->records ?? [];
        $state = $this->tableState($request);
        $term = $this->resolveSearchTerm($state);
        $columnSearches = $this->resolveColumnSearches($state);
        $filters = $this->resolveFilters($state);

        $keys = [];

        foreach ($records as $index => $record) {
            if (! $this->recordMatchesSearch($record, $term, $columnSearches)) {
                continue;
            }

            if (! $this->recordMatchesFilters($record, $filters)) {
                continue;
            }

            // The same selectability guarantee the query path gives (ADR-0040
            // S2), kept symmetric with it exactly as ADR-0022 D2 kept the two
            // matchers symmetric.
            if (! $this->isRecordSelectable($record)) {
                continue;
            }

            $rawKey = $record['_key'] ?? $index;
            $keys[] = is_scalar($rawKey) ? (string) $rawKey : (string) $index;
        }

        return $keys;
    }

    /**
     * The static source does not consult the request (ADR-0011 D2), so it never
     * carries a search value or an applied filter, which keeps a records based
     * table deterministic.
     *
     * GROUPING IS DECLARED, NOT SELECTED, on this source, for the same reason:
     * with no request to read, the active group can only be `defaultGroup()` and
     * the direction can only be ascending. The rows are also emitted in the order
     * the author handed them over, so the runs a static table groups into are the
     * ones already present in the array rather than ones an ORDER BY produced.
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
                'pageOptions' => $this->paginationPageOptions,
            ];

            // Emitted here too, so the two sources' pagination block keeps ONE
            // shape. A static source is always a single page, so the renderer's
            // own multi-page gate means these controls never actually draw; the
            // flag still says what the author asked for rather than the source's
            // accident of size.
            if ($this->hasExtremePaginationLinks()) {
                $pagination['extremeLinks'] = true;
            }
        }

        // groupsOnly() (ADR-0098) on a static source: the same report, from the
        // records already in hand.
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
            'sort' => $this->defaultSortState(),
            'group' => $this->groupState($grouping),
            // A static source is always a single page, so no run can carry over
            // from one and `continued` never applies here.
            'groups' => $grouping !== null && $this->hasSummarizedColumn()
                ? $this->recordGroupSummaries($this->groupDescriptors($records, $grouping, continuesPreviousPage: false), $records, $grouping)
                : $this->groupDescriptors($records, $grouping, continuesPreviousPage: false),
            'pagination' => $pagination,
            'search' => null,
            'columnSearches' => [],
            'filters' => [],
            // The static source is request blind (ADR-0011 D2), so the rows are
            // unfiltered and the summaries must be too: the ADR-0034 S1
            // invariant is that the footer never disagrees with the rows above
            // it. A single page also means a page row would duplicate the total.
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
            $row[$key] = $column->serializeCell($this->resolveArrayState($record, $key), $record);
        }

        return $this->withHiddenActions($this->withRecordClasses($this->withSelectable($this->withRecordUrl($row, $record, $rowKey), $record), $record), $record);
    }

    /**
     * Reserves `_class` beside the other three (ADR-0071), carrying the
     * RESOLVED class string rather than the author's union: the closure runs
     * here, `Arr::toCssClasses()` flattens v5's conditional array form, and the
     * renderer receives one string or nothing at all. Omitted when the table
     * declares no classes, when the closure answers null, and when the resolved
     * set is empty, so a table that does not use this stays byte identical.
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
     * Reserves `_selectable` beside `_key` and `_url` (ADR-0040 S2), and only
     * ever as `false`: selectable is the default, so a row the predicate
     * refuses is the non-default worth spending a wire key on, and canonical
     * minimisation keeps every other row silent. A row carrying it renders no
     * checkbox at all, matching v5, whose blade has no `@else` branch for a
     * non-selectable record rather than a disabled input.
     *
     * The reserved set is now exactly {_key, _url, _selectable, _class,
     * _hiddenActions}, which is the ADR-0011 D3 whitelist widened three times
     * more, and the security pin widens with it each time. `_hiddenActions`
     * (ADR-0080) is the only one whose value is a LIST rather than a scalar,
     * and its members are author-set action keys already proved unique at
     * declaration. `_class` (ADR-0071) is the only one of the five
     * whose value is author-authored text rather than a key, a url or a
     * boolean; it lands in the row element's `class` attribute through Vue's
     * own binding, which escapes it, so it can carry record-derived content
     * without becoming a markup sink.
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
     * Reserves `_hiddenActions` beside the other four (ADR-0080 D1), carrying
     * the keys of the row actions THIS row hides. The reserved set is now
     * exactly {_key, _url, _selectable, _class, _hiddenActions}, and the
     * ADR-0011 D3 whitelist and its security pin widen with it, which is the
     * fifth time and the same deliberate step each of the previous four took.
     *
     * WHY A ROW KEY RATHER THAN A CHANGED NODE. Row actions serialize ONCE for
     * the whole table, so a per-record condition has nowhere to live on the
     * action itself. v5 has no such split because it re-evaluates the action
     * inside a warm Livewire component per row. The row is where the variation
     * belongs, and `_selectable` is the shipped precedent for exactly this
     * shape: a per-record predicate whose answer rides the row.
     *
     * MINIMISED the way `_selectable` is. Visible is the default, so only a row
     * that actually hides something spends a wire key, and a table whose
     * actions ask no per-record question emits none at all. Unlike
     * `_selectable`'s bare `false`, the value is a LIST, because a row hides
     * some actions and not others and the renderer has to know which.
     *
     * The values are author-set keys (ADR-0080 D1a), which `pushRecordActions()`
     * has already proved present and unique for every action that varies, so a
     * key here always names exactly one action. They are keys rather than
     * labels or positions: a label is translatable and non-unique, and a
     * position breaks the moment an ActionGroup nests children.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withHiddenActions(array $row, mixed $record): array
    {
        $hidden = [];

        foreach ($this->recordActions as $action) {
            if (! $action->hasRecordVisibility() || $action->isVisibleForRecord($record)) {
                continue;
            }

            $key = $action->keyValue();

            if ($key !== null) {
                $hidden[] = $key;
            }
        }

        if ($hidden !== []) {
            $row['_hiddenActions'] = $hidden;
        }

        return $row;
    }

    /**
     * Reserves `_url` beside `_key` (ADR-0017 D5) when recordUrl() is set and
     * resolves to a non-null string for this row; omitted otherwise, keeping
     * the reserved pair exactly {_key, _url} and nothing else underscore
     * prefixed.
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
            // The scope guard runs again on the resolved value (ADR-0017
            // amendment 2026-07-25): registration only saw a literal, and a
            // Closure's string exists for the first time here.
            PlaceholderScope::Row->assert($url);

            $row['_url'] = $this->withTableStateOnUrl(
                str_replace('{key}', self::encodeRowKey($rowKey), $url),
            );
        }

        return $row;
    }

    /**
     * Appends the table's own logical query string to a record url when the
     * author opted in (ADR-0075 D2), so the record page's request carries the
     * definition of the set the reader came from and can re-derive a neighbour
     * at click time.
     *
     * THE WHITELIST IS THE SAVED-VIEW CAPTURE, reused rather than rewritten.
     * That is what makes the ride-along whitelisted by construction: a parameter
     * the dialect would refuse to store in a view cannot ride a record url
     * either, and the two can never drift apart into two different ideas of what
     * this table's state IS (ADR-0069 D1).
     *
     * The captured parameters are the RESOLVED ones, so a reader who arrived
     * through `?view=<key>` carries the families that view expanded into rather
     * than the view's name. A neighbour is then immune to the view being edited
     * or deleted mid-visit, and it echoes only what actually applied, which is
     * the dialect's own rule everywhere else.
     *
     * `page` is deliberately not among them: the set a neighbour comes from
     * spans every page, so carrying one would describe a window rather than a
     * set. The capture excludes it already.
     */
    private function withTableStateOnUrl(string $url): string
    {
        return $this->carriesStateOnRecordUrl() ? $this->appendTableStateToUrl($url) : $url;
    }

    /**
     * The same append, UNGATED, for a record-navigation node's neighbour urls
     * (ADR-0075 D2).
     *
     * The lever above is about whether the LIST hands the set to a record page
     * at all. Once a reader is navigating inside that set, the state has to ride
     * every step or the feature breaks after one: a neighbour url without it
     * lands on a page whose set is the whole table, so the second Next moves
     * through a different order and the position readout jumps. Found by the
     * browser test asserting the SECOND position rather than only the first.
     *
     * @internal
     */
    public function carryStateOnUrl(string $url): string
    {
        return $this->appendTableStateToUrl($url);
    }

    private function appendTableStateToUrl(string $url): string
    {
        // A records() source never consults the request (ADR-0011 D2): no search,
        // no filter, no sort, one page. It therefore HAS no request state, and
        // carrying any would claim a state its own rows do not reflect. Found by
        // the two ADR-0075 fixtures, whose crew table grew a `?per_page=` that
        // described nothing.
        if ($this->records !== null) {
            return $url;
        }

        // The saved-view capture MINUS the window parameters. The capture is the
        // right whitelist — a parameter the dialect would refuse to store in a
        // view cannot ride a record url either, and reusing it means the two
        // can never drift into different ideas of what this table's state IS —
        // but a set is not a window, and two of the families it stores describe
        // one. `page` is already outside the capture for exactly this reason;
        // `per_page` is the same category and comes out here, which the existing
        // record-url tests are what surfaced: with nothing else set, every row
        // url was growing a `?per_page=10` that changed nothing about the set.
        $captured = array_diff_key(
            $this->captureSavedViewParameters($this->tableState(request())),
            array_flip(self::WINDOW_PARAMETERS),
        );

        if ($captured === []) {
            return $url;
        }

        $query = http_build_query(
            $this->queryStringIdentifier === null
                ? $captured
                : [$this->queryStringIdentifier => $captured],
        );

        return $url.(str_contains($url, '?') ? '&' : '?').$query;
    }

    /**
     * The row key as the RENDERER would encode it. A cell url, an edit endpoint,
     * and a row action all substitute {key} client side through
     * encodeURIComponent; a row url substitutes here instead, because it is
     * already resolved per row. The point of the 2026-07-26 amendment is that
     * two APIs spelled the same way behave the same way, so the encoding has to
     * agree too: rawurlencode differs from encodeURIComponent on exactly the
     * five sub-delimiters below, which are unreserved to the JS function.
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
        // The filtered builder is the ADR-0022 D2 resolution path, shared with
        // filteredQuery() so rendering and a select-all resolution apply search
        // and filters through the one applier. serializeQuery adds the sort and
        // pagination that resolution deliberately omits.
        $this->assertPathColumnsAreQueryable();

        $query = $this->searchedAndFilteredQuery($request);

        if ($query === null) {
            throw new InvalidArgumentException('A table needs a data source: call query() or records().');
        }

        $state = $this->tableState($request);

        $search = $this->resolveSearchTerm($state);
        $columnSearches = $this->resolveColumnSearches($state);
        $filters = $this->resolveFilters($state);

        // The ordering composition (ADR-0038 O1): the applier reorders away
        // whatever the base query carried before stating the table's own, and a
        // table that resolves no order leaves the base query's alone. The wire
        // state is resolved SEPARATELY from the clauses (ADR-0045): an order can
        // be an expression, and the reader's header affordance is still one
        // column and one direction, so the two are asked for independently
        // rather than derived from each other.
        // THE REORDER MODE OVERRIDES THE ORDER (ADR-0055 D5). While it is on, the
        // table is ordered by its sequence column and the reader's sort is not
        // applied, which is v5's behaviour: `applySortingToTableQuery()`
        // early-returns an `orderBy(reorderColumn)` before the user sort and the
        // default sort alike. The wire's `sort` goes null with it, so the header
        // draws no active column and the renderer suppresses the control.
        //
        // Where Oriel diverges is what happens NEXT: applyOrder() still appends
        // the defaultKeySort tiebreaker behind the sequence column, where v5
        // returns before its own, leaving rows that tie on a duplicate or null
        // sequence in an unstable order.
        $reordering = $this->isReordering($state);

        $sort = $reordering ? null : $this->resolveSort($state);

        // Grouping's clause leads the order (ADR-0058 D3), so a reader's sort
        // orders WITHIN each group rather than across the table, which is the only
        // reading that keeps a group's rows contiguous. resolveGrouping() returns
        // null while reordering, which is v5's own one-directional rule.
        $grouping = $this->resolveGrouping($state);
        $this->assertGroupsSummarizable();

        // groupsOnly() (ADR-0098): one summary row per group across the whole
        // filtered set, so there are no records to fetch, no page to cut and no
        // sort to apply, which v5 ignores in this mode too. The footer keeps its
        // total; a page row would have no page.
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

        // The ordering step is SHARED with record-to-record navigation
        // (ADR-0075), which resolves a neighbour out of the same ordered set the
        // reader is looking at. Extracted rather than repeated so the two cannot
        // disagree about what "next" means: render equals resolution, exactly as
        // ADR-0022 D2 established it for search and filters.
        $query = $this->orderQuery($query, $state);

        // Snapshot the sorted, unpaginated builder BEFORE paginating. Eloquent's
        // paginate() calls forPage() on the same instance rather than a clone, so
        // $query carries this page's limit and offset afterwards; summarizing it
        // then would report the page window everywhere the total was asked for.
        $summaryQuery = clone $query;

        // ADR-0071 D2, `paginated(false)`. With pagination off there is no page
        // to clamp and no paginator to read a total off, so the clamps are not
        // reached at all rather than being reached and ignored. v5 branches in
        // the same place and to the same shape: `$query->get()` instead of a
        // paginator (`Concerns/HasRecords.php:171-176`, v5.7.6), which is why its
        // view can derive `$hasPagination` from the record set's runtime TYPE.
        $pageName = $this->pageParameterName();
        $previousCursor = null;
        $nextCursor = null;

        if ($this->isPaginated()) {
            $pageOption = $this->resolvePageOption($state);
            $page = $this->resolvePage($state);

            // `'all'` cannot become a row count until the FILTERED total is
            // known, so the count runs first and is handed back to the paginator
            // as `total:` rather than being computed twice (v5 does the same, for
            // the same reason). Every other option skips the extra query.
            $total = $pageOption === self::ALL_PAGES
                ? (clone $query)->toBase()->getCountForPagination()
                : null;

            $perPage = $this->pageSizeFor($pageOption, $total ?? 0);

            $mode = $this->getPaginationMode();

            // ADR-0100 D4. Neither mode counts, so the wire carries what v5's
            // pager reads off each paginator (`onFirstPage()`, `hasMorePages()`,
            // the two cursors) and no total or last page.
            if ($mode === PaginationMode::Cursor) {
                // THE CLAMP (ADR-0100 D4). A Laravel cursor is unsigned base64
                // JSON, so a reader can edit one by hand: an undecodable token
                // already reads as no cursor, but one that decodes and names no
                // order column throws from Cursor::parameter() as the query is
                // built. It starts at the first page, as the page clamp floors a
                // bad page number at 1, rather than answering with a 500.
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
                    'pageOptions' => $this->paginationPageOptions,
                    'previousCursor' => $previousCursor?->encode(),
                    'nextCursor' => $nextCursor?->encode(),
                ], static fn (mixed $value): bool => $value !== null);
            } elseif ($mode === PaginationMode::Simple) {
                $paginator = (clone $query)->simplePaginate($perPage, ['*'], $pageName, $page);

                // Past the end there is no count to clamp to, and v5 leaves an
                // empty page with no pager to leave it by; the first page is
                // the one page known to exist, as the cursor clamp decides.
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
                    'pageOptions' => $this->paginationPageOptions,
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

                // The wire carries the selected OPTION, so `'all'` survives the round
                // trip and the reader's control still shows what they chose. The
                // renderer reads the row range off page/total when it is `'all'`.
                $pagination = [
                    'page' => $currentPage,
                    'perPage' => $pageOption,
                    'total' => $paginator->total(),
                    'lastPage' => $paginator->lastPage(),
                    'pageOptions' => $this->paginationPageOptions,
                ];

                // ADR-0071. Pager chrome, so it rides the pagination block rather
                // than becoming a table-level prop of its own: everything the bar
                // draws is described in one place.
                if ($this->hasExtremePaginationLinks()) {
                    $pagination['extremeLinks'] = true;
                }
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

        // D2, the across-pages verdict. v5 splits a group at the page boundary and
        // re-emits its header with nothing marking it, because
        // $previousRecordGroupTitle is re-initialized per page render
        // (index.blade.php:2001, v5.7.6), so a continued group reads exactly like a
        // new one. Oriel splits the same way and says so, which costs ONE extra
        // single-row read of the row immediately before this page: the same shape
        // v5 already pays for its own next-page summary peek.
        $continues = false;

        if ($grouping !== null && ($currentPage > 1 || $previousCursor !== null)) {
            // A cursor page has no offset, so it reads the row before it the way
            // v5 reads the row after one: one row, off the page's own cursor.
            $previous = $previousCursor !== null
                ? ((clone $summaryQuery)->cursorPaginate(1, ['*'], $pageName, $previousCursor)->items()[0] ?? null)
                : (clone $summaryQuery)->skip(($currentPage - 1) * $perPage - 1)->first();

            $continues = $previous !== null
                && $items !== []
                && $grouping['group']->resolveKey($previous) === $grouping['group']->resolveKey($items[0]);
        }

        $groups = $this->groupDescriptors($items, $grouping, $continues);

        // The one grouped read both per-group consumers share (ADR-0097 D3,
        // ADR-0098), run once when either needs it.
        $keyedGroups = $grouping !== null && $groups !== [] && ($this->hasSummarizedColumn() || $this->selectsGroupsAcrossPages())
            ? $this->keyedGroups($summaryQuery, $grouping)
            : null;

        // ADR-0097 D3. The trailing run keeps its summary only if its group ends
        // on this page, v5's rule, which costs one single-row read of the row
        // after it, and only when there is a next page to read.
        if ($grouping !== null && $keyedGroups !== null && $this->hasSummarizedColumn()) {
            $lastEndsHere = true;

            if ($hasMorePages) {
                // v5's own peek at the next page's first row, by cursor where
                // there is one (`Concerns/CanSummarizeRecords.php:46-58`, v5.8.4).
                $next = $nextCursor !== null
                    ? ((clone $summaryQuery)->cursorPaginate(1, ['*'], $pageName, $nextCursor)->items()[0] ?? null)
                    : (clone $summaryQuery)->skip($currentPage * $perPage)->first();

                $lastEndsHere = $next === null || $grouping['group']->resolveKey($next) !== $groups[count($groups) - 1]['key'];
            }

            $groups = $this->queryGroupSummaries($groups, $summaryQuery, $grouping, $lastEndsHere, $keyedGroups);
        }

        // ADR-0098 D1/D3: the group checkbox covers its whole group across every
        // page, as v5's does unless selectCurrentPageOnly().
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
            // $query already carries the search, the filters, and the sort, so
            // both summary rows inherit the ADR-0034 S1 invariant structurally:
            // they aggregate the very builder these rows were paginated out of.
            'summaries' => $this->hasSummarizedColumn()
                ? $this->querySummaryRows($summaryQuery, $currentPage, $perPage, $hasPages)
                : [],
        ];
    }

    /**
     * What a withheld table still reports (ADR-0099 member 5): the reader's
     * sort, search, filters, column searches and grouping, so the chrome paints
     * the state the records will arrive in, and none of the records, pages,
     * group runs or summaries. The state resolvers are the ones serializeQuery()
     * uses; the builder is never touched, so none of the author's search or
     * filter closures run.
     *
     * @return array{rows: list<array<string, mixed>>, sort: array{column: string, direction: string}|null, group: array<string, mixed>|null, groups: list<array<string, mixed>>, pagination: array<string, mixed>|null, search: string|null, columnSearches: array<string, string>, filters: array<string, mixed>, summaries: list<array{heading: string, values: array<string, mixed>}>}
     */
    private function serializeWithheldQuery(Request $request): array
    {
        // A records() closure is withheld the same way (ADR-0100 D3): its state
        // resolves here and the closure itself runs on the follow-up. Its paths
        // are the closure's to resolve, so there is no model to check them on.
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
     * A records() closure's page (ADR-0100 D3). The state is the query path's,
     * resolved by the same resolvers and clamped by the same bounds, and the
     * closure applies it, so ADR-0038 O1 holds in its amended form: the table
     * owns the state, and a source the table cannot hold applies it.
     *
     * WHAT THE CLOSURE RETURNS DECIDES THE PAGER, as it does in v5 (whose view
     * reads the record set's runtime type): a LengthAwarePaginator draws the
     * numbered pager, a simple Paginator draws Previous and Next, a
     * CursorPaginator draws the cursor pager, and plain rows are one page, as a
     * records() array is. Summaries and groups never reach here: the build
     * refused them before the closure ran.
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
     * Resolves the reader's state and runs the closure with it, under v5's
     * eight names (`tables/src/Concerns/HasRecords.php:102-111`, v5.8.4). Shared
     * by the render and by selection, so the page a selection resolves against
     * is the page the reader saw.
     *
     * Three things differ from v5, each recorded in ADR-0100's build record.
     * `sortColumn` and `sortDirection` carry the RESOLVED sort, a declared
     * default included, because the header draws the declared primary as the
     * active column (ADR-0038 O2) and the rows must agree with it; v5 hands its
     * closure null until the reader clicks. `filters` carries the applied
     * filters only, each in the field-keyed shape its URL carries (`isActive`,
     * `value`, `values`, or a schema filter's own field names), where v5 hands
     * over every declared filter's form state. And `page` is the opaque cursor
     * on a table declaring paginationMode(Cursor), which is how the table knows
     * to read its page key as a token rather than floor it as a number.
     *
     * @return ResolvedDataSource
     */
    private function resolveDataSource(Request $request): array
    {
        // Once per request, however many resolvers a handler calls: a bulk handler
        // that resolves its selection and then reconciles it would otherwise ask
        // a remote source for the same page twice, where v5 caches the page it
        // fetched. Keyed by the REQUEST rather than held on the table, because a
        // table built once can outlive the request it answered (ADR-0101 F1).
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
        ]);

        if ($mode === PaginationMode::Cursor) {
            $cursor = $this->resolveCursor($state);

            // The cursor clamp the query path applies (ADR-0100 D4): a hand-edited
            // token that decodes and names no order column throws from Laravel's
            // Cursor::parameter(), and the first page is the answer to it.
            // Only Laravel's own cursor failure is caught: an UnexpectedValueException
            // the closure raises for a reason of its own (an API answering with a
            // payload it did not expect) reaches the reader as the error it is,
            // rather than as a silent first page (found by the refuter).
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

            // The upper page clamp (ADR-0011 D3), one extra call and only for an
            // address past the end: the last page for a counted pager, the first
            // for a simple one, which has no count to clamp to.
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
     * Holds what the closure returned to what the table can draw, and refuses a
     * pager the reader could not use: a page on a table that draws no pager, a
     * cursor page the table read as a number, a mode the closure did not answer
     * in, and extreme links beside a pager with no last page.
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
     * The rows of a closure's result, keyed as v5 keys them: a row's own `_key`
     * where it carries one, otherwise its key in what the closure returned, so a
     * `forPage()` slice keeps its place across pages (v5's `mapWithKeys` over
     * `ArrayRecord::getKeyName()`, `tables/src/Concerns/HasRecords.php:124-135`;
     * v5's reserved name is `__key`, Oriel's has always been `_key`).
     *
     * @param  LengthAwarePaginator<array-key, mixed>|Paginator<array-key, mixed>|CursorPaginator<array-key, mixed>|Collection<array-key, mixed>  $result
     * @return array<array-key, array<string, mixed>|Model>
     */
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
     * Rows keyed by their row key, the way v5 re-keys them (`mapWithKeys`,
     * `tables/src/Concerns/HasRecords.php:124-135`): a row's own scalar `_key`,
     * otherwise its key in what the closure returned, and a later row sharing a
     * key replaces the earlier one. ONE rule for the render and for selection,
     * so a key a reader ticked is the key a handler resolves (the refuter found
     * the two disagreeing over a non-scalar `_key`, and duplicates drawn twice
     * under one key).
     *
     * @param  array<array-key, array<string, mixed>|Model>  $items
     * @return array<string, array<string, mixed>|Model>
     */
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
     * The pagination block for what the closure returned, in the three shapes
     * the query path already emits, so the renderer draws a closure's pager
     * with no new vocabulary.
     *
     * @param  LengthAwarePaginator<array-key, mixed>|Paginator<array-key, mixed>|CursorPaginator<array-key, mixed>|Collection<array-key, mixed>  $result
     * @return array<string, mixed>|null
     */
    private function dataSourcePagination(LengthAwarePaginator|Paginator|CursorPaginator|Collection $result, int|string|null $pageOption): ?array
    {
        // Plain rows are every row there is, and v5 draws a pager only for a
        // paginator (`tables/resources/views/index.blade.php:153`). A block here
        // would paint "Showing 1 to 5 of 12" above twelve rows, beside a
        // page-size select that changes nothing (found by the refuter).
        if ($pageOption === null || $result instanceof Collection) {
            return null;
        }

        if ($result instanceof CursorPaginator) {
            return array_filter([
                'perPage' => $pageOption,
                'pageOptions' => $this->paginationPageOptions,
                'previousCursor' => $result->previousCursor()?->encode(),
                'nextCursor' => $result->nextCursor()?->encode(),
            ], static fn (mixed $value): bool => $value !== null);
        }

        if (! $result instanceof LengthAwarePaginator) {
            return array_filter([
                'page' => $result->currentPage(),
                'perPage' => $pageOption,
                'pageOptions' => $this->paginationPageOptions,
                'hasMorePages' => $result->hasMorePages() ?: null,
            ], static fn (mixed $value): bool => $value !== null);
        }

        $pagination = ['page' => $result->currentPage(), 'perPage' => $pageOption, 'total' => $result->total(), 'lastPage' => $result->lastPage(), 'pageOptions' => $this->paginationPageOptions];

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
            $row[$key] = $column->serializeCell($this->resolveRecordState($model, $key), $model);
        }

        return $this->withHiddenActions($this->withRecordClasses($this->withSelectable($this->withRecordUrl($row, $model, $rowKey), $model), $model), $model);
    }

    /**
     * A table draws its actions in its props rather than as children, so the
     * page's search for a reactive modal action (ADR-0102) is handed them here:
     * the row, toolbar, header and empty-state actions.
     *
     * @return list<Component>
     */
    public function actionSearchChildren(): array
    {
        return [...$this->recordActions, ...$this->toolbarActions, ...$this->headerActions, ...$this->emptyStateActions];
    }

    /**
     * Every Select inside the table's action schemas (record and toolbar
     * alike, groups included), the surface the ADR-0031 async plumbing walks.
     *
     * @return list<Select>
     */
    private function actionSchemaSelects(): array
    {
        return $this->selectFieldsIn([...$this->recordActions, ...$this->toolbarActions]);
    }

    /**
     * Injects the resource options route URL (ADR-0031 D2) into every
     * async-search select in an action schema that carries no explicit
     * optionsUrl. Resource::getTable() calls this; an app wiring its own
     * route uses optionsUrl() directly.
     *
     * @param  callable(string): string  $urlFor
     */
    public function prepareAsyncOptionUrls(callable $urlFor): static
    {
        $this->injectAsyncOptionUrls($this->actionSchemaSelects(), $urlFor);

        // The filters too, since ADR-0061 V5. A lazy relationship filter needs an
        // endpoint the way a lazy select does, and a filter's optionsUrl used to
        // be author-supplied only — so without this the breaking lazy default
        // would refuse every relationship()->searchable() filter on a resource
        // with no fix the author could reach for.
        foreach ($this->filters as $filter) {
            if ($filter instanceof SelectFilter && $filter->hasAsyncSearch()) {
                $filter->injectOptionsUrl($urlFor($filter->name()));
            }
        }

        return $this;
    }

    /**
     * The async-search FILTER the resource options route was asked for
     * (ADR-0061 V5), or null so the route falls through to the selects and then
     * 404s. A filter resolves its own relationship against the table's query
     * model, exactly as the field does.
     */
    public function findAsyncFilter(string $name): ?SelectFilter
    {
        foreach ($this->filters as $filter) {
            if ($filter instanceof SelectFilter && $filter->name() === $name && $filter->hasAsyncSearch()) {
                return $filter;
            }
        }

        return null;
    }

    /**
     * The async-search select the resource options route was asked for
     * (ADR-0031 D2), or null so the route 404s. Hands the table's query model
     * to the field first, since the built-in relationship search needs it.
     */
    public function findAsyncSelect(string $name): ?Select
    {
        if ($this->query !== null) {
            foreach ($this->actionSchemaSelects() as $select) {
                $select->resolveUsingModel($this->query->getModel()::class);
            }
        }

        return $this->asyncSelectNamed($this->actionSchemaSelects(), $name);
    }

    // ---------------------------------------------------------------------
    // The ADR-0011 D3 page and page-size clamps. ADR-0016 keeps the security
    // boundary on the spine, naming these among the three protections that must
    // not move into a trait; they had drifted into CanPaginateRecords, whose own
    // request-to-query step never calls them. `serializeQuery()` does, and it is
    // here (moved back 2026-08-18).
    // ---------------------------------------------------------------------

    /**
     * The requested page number, floored at 1 and capped at a billion (ADR-0011
     * D3 bounds the real upper end against the paginator's own last page).
     *
     * THE CAP IS A GUARD, not a bound. A page past `PHP_INT_MAX` saturates the
     * cast, and the offset a paginator computes from it overflows into a float,
     * which answered an address-bar edit with a 500 on every paginated table
     * (found by the ADR-0102 refuter, and older than that record). A billion
     * pages times the largest page size anyone offers stays an integer, and the
     * last-page clamp then brings it down to a page that exists.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     */
    private function resolvePage(array $state): int
    {
        $raw = $state['page'] ?? null;

        return min(self::MAX_PAGE, max(1, is_scalar($raw) ? (int) $raw : 1));
    }

    /**
     * The matching count a mode that skips the count still owes a selectable
     * table, because "select all matching" is sized by it. v5 runs the same
     * count in the same case (`Concerns/HasBulkActions.php:226-230`, v5.8.4),
     * and nowhere else, so a table with no selection still skips it. There is
     * no last page beside it, which is how the pager knows it is not counted.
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
     * The requested cursor, the opaque string on this table's page key
     * (ADR-0100 D4). Always a string, for two measured reasons. A null hands
     * resolution to Laravel's request resolver, which looks the cursor name up
     * as a literal key, so a namespaced table's `tasks[page]` is never found and
     * that table could not leave its first page. And the clamp's fallback must
     * not let the resolver read the same bad token back and throw again. An
     * empty string decodes to no cursor, which is the first page.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     */
    private function resolveCursor(array $state): string
    {
        $raw = $state['page'] ?? null;

        return is_string($raw) ? $raw : '';
    }

    /**
     * The selected page OPTION, taken from the request only when it is one of
     * the declared options, and clamped to the default otherwise (ADR-0011 D3).
     *
     * Returns the option rather than a row count, because `'all'` cannot become
     * a count until the filtered total is known, which is one query later.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     * @return int|'all'
     */
    private function resolvePageOption(array $state): int|string
    {
        $raw = $state['per_page'] ?? null;

        if ($raw === self::ALL_PAGES) {
            return in_array(self::ALL_PAGES, $this->paginationPageOptions, true)
                ? self::ALL_PAGES
                : $this->getDefaultPaginationPageOption();
        }

        $requested = is_scalar($raw) ? (int) $raw : 0;

        return in_array($requested, $this->paginationPageOptions, true) ? $requested : $this->getDefaultPaginationPageOption();
    }

    /**
     * The row count one page holds, which is what the paginator needs.
     *
     * FLOORED AT 1, and that is not defensive tidiness. `'all'` resolves to the
     * filtered total, an empty table's total is zero, and Laravel's
     * `LengthAwarePaginator::lastPage()` divides by the page size — so a zero
     * would throw `DivisionByZeroError` on an empty table the moment a reader
     * chose "All". v5 has the same shape and no floor.
     */
    private function pageSizeFor(int|string $option, int $total): int
    {
        return $option === self::ALL_PAGES ? max(1, $total) : max(1, (int) $option);
    }
}
