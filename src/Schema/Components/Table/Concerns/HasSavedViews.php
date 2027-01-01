<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Concerns\HasSavedConfigurations;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\QueryBuilder\InvalidRuleTree;

/**
 * The table half of saved views; the collection, endpoints and authorization live in
 * HasSavedConfigurations. A view is applied by navigating to `?view=<key>` and the server expands
 * it into table state, which contains the QueryBuilder filter's 422 on a stale rule tree, lets a
 * shared link follow later edits of the view, keeps stored parameters off the client, and makes
 * the default view expressible. The expansion seeds: a family the request carries wins, so
 * changing one filter keeps the view's sort and marks the view modified; `filter[name]=` clears as
 * usual. It runs inside tableState(), so render and resolution see the same state.
 */
trait HasSavedViews
{
    use HasSavedConfigurations;

    /**
     * The capture list plus the three a view never stores: what the client drops before applying a
     * view, and what "the request carries its own state" means.
     *
     * @var list<string>
     */
    public const array STATE_PARAMETERS = ['sort', 'group', 'search', 'column_search', 'filter', 'per_page', 'tab', 'page', 'reordering', 'view'];

    /** @var array<string, mixed>|null */
    private ?array $savedViewsSave = null;

    /** @var array<string, mixed>|null */
    private ?array $savedViewsDelete = null;

    /**
     * Oriel never stores one: the application owns the model, migration, routes and gate. Oriel
     * owns the wire, the picker, the capture and the boundary.
     *
     * @param  array<SavedView>  $views
     */
    public function savedViews(array $views): static
    {
        $this->registerSavedConfigurations($views);

        return $this;
    }

    /**
     * The client sends the label and, optionally, its column state; the live query string rides
     * the url so the server captures what the reader sees.
     */
    public function saveViewUsing(string $url, string $method = 'post'): static
    {
        $this->savedViewsSave = $this->configurationEndpoint($url, $method, 'post', 'save');

        return $this;
    }

    /** The client substitutes `{key}` with the view's key. */
    public function deleteViewUsing(string $url, string $method = 'delete'): static
    {
        if (! str_contains($url, '{key}')) {
            throw new InvalidArgumentException('A view delete URL needs a {key} placeholder, because it has to name which view is being deleted.');
        }

        $this->savedViewsDelete = $this->configurationEndpoint($url, $method, 'delete', 'delete');

        return $this;
    }

    /**
     * Evaluated server side with `$viewer`, `$configuration` (null when creating) and `$request`.
     * Anything but a literal true refuses.
     */
    public function authorizeSavedViewsUsing(Closure $callback): static
    {
        $this->declareSavedConfigurationAuthorization($callback);

        return $this;
    }

    /**
     * Drops every saved view and both endpoints, for a ModalTableSelect's table: a picker is not
     * where a view is applied or saved.
     *
     * @internal
     */
    public function withoutSavedViews(): static
    {
        $this->registerSavedConfigurations([]);
        $this->savedViewsSave = null;
        $this->savedViewsDelete = null;

        return $this;
    }

    /** A table with saveViewUsing() and neither of these refuses to serialize. */
    public function savedViewsWithoutAuthorization(): static
    {
        $this->waiveSavedConfigurationAuthorization();

        return $this;
    }

    /**
     * At serialization, so the author learns on page load, not when a reader clicks.
     *
     * @throws InvalidArgumentException
     */
    private function assertSavedViewsAreComplete(): void
    {
        if ($this->savedViewsSave === null && $this->savedViewsDelete === null) {
            return;
        }

        $this->assertSavedConfigurationAuthorizationDeclared('table', 'authorizeSavedViewsUsing()', 'savedViewsWithoutAuthorization()');
    }

    public function hasSavedViews(): bool
    {
        return $this->registeredSavedConfigurations() !== [] || $this->savedViewsSave !== null;
    }

    /**
     * Authorizes a save and returns what may be stored: the canonical captured parameters and the
     * bounded column state; the application's controller stores it. Authorization comes first. The
     * label is ordinary input for the FormRequest.
     *
     * @return array{parameters: array<string, mixed>, columns?: array{order: list<string>, hidden: list<string>}}
     *
     * @throws AuthorizationException
     */
    public function validateSavedView(Request $request): array
    {
        if ($this->savedViewsSave === null) {
            throw new InvalidArgumentException('This table declares no saveViewUsing() endpoint, so it has no view save to validate.');
        }

        $this->assertSavedConfigurationAuthorizationDeclared('table', 'authorizeSavedViewsUsing()', 'savedViewsWithoutAuthorization()');

        $this->authorizeSavedConfiguration($request, null, __('oriel::tables.saved_view_save_not_allowed'));

        $captured = ['parameters' => $this->captureSavedViewParameters($this->requestParameters($request))];

        $columns = $request->input('columns');

        if (is_array($columns)) {
            $captured['columns'] = $this->boundColumnState($columns);
        }

        return $captured;
    }

    /**
     * Resolved from this table's own list, so one table's endpoint cannot delete another's view.
     *
     * @throws AuthorizationException
     */
    public function validateSavedViewDeletion(Request $request, string $key): SavedView
    {
        $this->assertSavedConfigurationAuthorizationDeclared('table', 'authorizeSavedViewsUsing()', 'savedViewsWithoutAuthorization()');

        $view = $this->findSavedConfiguration($key);

        if (! $view instanceof SavedView) {
            throw new AuthorizationException(__('oriel::tables.saved_view_unknown_boundary'));
        }

        $this->authorizeSavedConfiguration($request, $view, __('oriel::tables.saved_view_delete_not_allowed'));

        return $view;
    }

    /**
     * The expanded state: saving while a view is applied captures that view as the reader narrowed
     * it.
     *
     * @return array<string, mixed>
     */
    private function requestParameters(Request $request): array
    {
        return $this->tableState($request);
    }

    /**
     * Captured through the resolvers, so an unsortable column, an undeclared filter, an
     * out-of-vocabulary option or an unoffered page size can never be stored; drift can only come
     * from a later schema change. The resolved value is stored, pinning the view against a later
     * defaultSort() change. Keys are sorted so equal states compare equal.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function captureSavedViewParameters(array $state): array
    {
        $captured = [];

        if (($sort = $this->resolveSort($state)) !== null) {
            $captured['sort'] = ($sort['direction'] === 'desc' ? '-' : '').$sort['column'];
        }

        // Both resolvers: resolveGrouping() answers null for "never grouped" and "explicitly
        // ungrouped", which a capture must tell apart (nothing stored versus an empty string).
        $requestedGroup = $this->requestedGrouping($state);

        if ($requestedGroup !== null && $requestedGroup['group'] === null) {
            $captured['group'] = '';
        } elseif (($grouping = $this->resolveGrouping($state)) !== null) {
            $captured['group'] = ($grouping['direction'] === 'desc' ? '-' : '').$grouping['group']->getId();
        }

        if (($term = $this->resolveSearchTerm($state)) !== null && $term !== '') {
            $captured['search'] = $term;
        }

        if (($columnSearches = $this->resolveColumnSearches($state)) !== []) {
            ksort($columnSearches);
            $captured['column_search'] = $columnSearches;
        }

        $filters = $this->captureFilterParameters($state);

        if ($filters !== []) {
            $captured['filter'] = $filters;
        }

        $captured['per_page'] = (string) $this->resolvePageOption($state);

        if (($tab = $this->activeTabKey($state)) !== null) {
            $captured['tab'] = $tab;
        }

        ksort($captured);

        return $captured;
    }

    /**
     * In the field-keyed wire spelling. The one catch site: a QueryBuilder filter throws
     * InvalidRuleTree on a stale rule, and neither a capture nor an expansion may 422 a page.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function captureFilterParameters(array $state): array
    {
        try {
            $applied = $this->resolveFilters($state);
        } catch (InvalidRuleTree) {
            return [];
        }

        $captured = [];

        foreach ($this->filters as $filter) {
            if (! array_key_exists($filter->name(), $applied)) {
                // A defaulted filter is only absent when the reader cleared it.
                if ($filter->defaultValue() !== null) {
                    $captured[$filter->name()] = '';
                }

                continue;
            }

            $value = $filter->wireValue($applied[$filter->name()]);

            if ($value !== []) {
                $captured[$filter->name()] = $value;
            }
        }

        ksort($captured);

        return $captured;
    }

    /**
     * An unknown column key is dropped rather than refusing the save: a reader's stored column
     * state may predate a rename, and the column manager drops such keys too. So is a hidden key
     * the manager cannot toggle, since a view hiding a column the reader cannot bring back would
     * strand it.
     *
     * @param  array<mixed>  $columns
     * @return array{order: list<string>, hidden: list<string>}
     */
    private function boundColumnState(array $columns): array
    {
        $declared = array_map(static fn (object $column): string => $column->key, $this->flatColumns);
        $toggleable = array_map(
            static fn (object $column): string => $column->key,
            array_filter($this->flatColumns, static fn (object $column): bool => $column->isToggleable),
        );

        $clean = static function (mixed $keys, array $pool): array {
            if (! is_array($keys)) {
                return [];
            }

            $kept = [];

            foreach ($keys as $key) {
                if (is_string($key) && in_array($key, $pool, true) && ! in_array($key, $kept, true)) {
                    $kept[] = $key;
                }
            }

            return $kept;
        };

        $order = $clean($columns['order'] ?? null, $declared);

        $this->refuseOrderThatSplitsAGroup($order, $declared);

        return [
            'order' => $order,
            'hidden' => $clean($columns['hidden'] ?? null, $toggleable),
        ];
    }

    /**
     * The renderer's reading of a stored order: a column the order leaves out is seated after the
     * last present member of its own group, so a short order keeps its groups, and any other goes
     * to the tail in declaration order.
     *
     * @param  list<string>  $order
     * @param  list<string>  $declared
     * @return list<string>
     */
    private function reconcileColumnOrder(array $order, array $declared): array
    {
        $groups = array_map(
            static fn (ColumnGroup $group): array => array_map(static fn (Column $member): string => $member->key, $group->getColumns()),
            $this->columnGroups,
        );

        foreach (array_diff($declared, $order) as $key) {
            $members = [];

            foreach ($groups as $group) {
                if (in_array($key, $group, true)) {
                    $members = $group;
                }
            }

            $anchor = -1;

            foreach ($order as $index => $candidate) {
                if (in_array($candidate, $members, true)) {
                    $anchor = $index;
                }
            }

            array_splice($order, $anchor === -1 ? count($order) : $anchor + 1, 0, [$key]);
        }

        return $order;
    }

    /**
     * A group's members are one run, so an order that would split one is refused, where an unknown
     * or repeated key is dropped: the reader's own state never splits a group, so this is a forged
     * or broken payload and not a stale one. It is judged as the renderer will read it, with the
     * keys the order leaves out appended in declaration order and the fixed block at the start,
     * since the client throws a split order away for the declared one. The members are the ones
     * this request serializes, so a member the author hid is neither named nor counted, and the
     * message names nothing.
     *
     * @param  list<string>  $order
     * @param  list<string>  $declared
     *
     * @throws ValidationException
     */
    private function refuseOrderThatSplitsAGroup(array $order, array $declared): void
    {
        $reconciled = $this->reconcileColumnOrder($order, $declared);

        if ($this->hasReorderableColumns()) {
            $fixed = array_map(
                static fn (Column $column): string => $column->key,
                array_values(array_filter($this->flatColumns, static fn (Column $column): bool => $column->isFixed)),
            );

            $reconciled = [...$fixed, ...array_values(array_diff($reconciled, $fixed))];
        }

        foreach ($this->columnGroups as $group) {
            $positions = [];

            foreach ($group->getColumns() as $member) {
                if (! $member->isHidden()) {
                    $positions[] = array_search($member->key, $reconciled, true);
                }
            }

            if ($positions !== [] && max($positions) - min($positions) + 1 !== count($positions)) {
                throw ValidationException::withMessages(['columns.order' => [__('oriel::tables.saved_view_columns_split_group')]]);
            }
        }
    }

    /**
     * Called from tableState(). A known `view` seeds its parameters; an unknown one is left alone
     * and reported (never a silent fallback to the default); a request with no table state takes
     * the default view, if any.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function expandSavedView(array $state): array
    {
        $view = $this->appliedSavedView($state);

        if (! $view instanceof SavedView) {
            return $state;
        }

        $seeded = $state;

        foreach ($view->storedParameters() as $family => $value) {
            // Seeding: the request's own value for a family wins.
            if (! array_key_exists($family, $seeded)) {
                $seeded[$family] = $value;
            }
        }

        // Contained here, where the view contributes, or a stale rule tree would 422 the page from
        // serializeQuery(). Only when the request stated no filter, dropping only the seeded key,
        // so a client-sent tree still hits the boundary unchanged.
        if (! array_key_exists('filter', $state) && array_key_exists('filter', $seeded)) {
            try {
                $this->resolveFilters($seeded);
            } catch (InvalidRuleTree) {
                unset($seeded['filter']);
            }
        }

        return $seeded;
    }

    /** @param  array<string, mixed>  $state */
    private function appliedSavedView(array $state): ?SavedView
    {
        $requested = $state['view'] ?? null;

        if (is_string($requested) && $requested !== '') {
            $view = $this->findSavedConfiguration($requested);

            return $view instanceof SavedView ? $view : null;
        }

        if ($this->requestCarriesTableState($state)) {
            return null;
        }

        $default = $this->defaultSavedConfiguration();

        return $default instanceof SavedView ? $default : null;
    }

    /**
     * `view` is excluded: naming a view is the request's state.
     *
     * @param  array<string, mixed>  $state
     */
    private function requestCarriesTableState(array $state): bool
    {
        return array_any(self::STATE_PARAMETERS, static fn (string $family): bool => $family !== 'view' && array_key_exists($family, $state));
    }

    /**
     * Which of an applied view's stored families did not survive: its stored parameters against a
     * fresh capture of the state they expanded into, through the same function the save uses, so
     * the comparison is exact and catches partial losses. Families the request overrode are not
     * reported.
     *
     * @param  array<string, mixed>  $state  The expanded state.
     * @param  array<string, mixed>  $requested  The raw request slice.
     * @return list<string>
     */
    private function savedViewDrift(SavedView $view, array $state, array $requested): array
    {
        $recaptured = $this->captureSavedViewParameters($state);
        $drifted = [];

        foreach ($view->storedParameters() as $family => $stored) {
            if (array_key_exists($family, $requested)) {
                continue;
            }

            if (($recaptured[$family] ?? null) !== $stored) {
                $drifted[] = $family;
            }
        }

        return $drifted;
    }

    /**
     * A view's wire object, marked `undeletable` where the authorization closure refuses this
     * reader the delete, so the picker draws no control that is certain to be refused. The same
     * closure and the same verdict the delete boundary reaches; a table with no delete endpoint or
     * no closure marks nothing.
     *
     * @return array<string, mixed>
     */
    private function savedViewItem(SavedView $view): array
    {
        $item = $view->toArray();

        if ($this->savedViewsDelete === null) {
            return $item;
        }

        try {
            $this->authorizeSavedConfiguration(request(), $view, '');
        } catch (AuthorizationException) {
            $item['undeletable'] = true;
        }

        return $item;
    }

    /**
     * Every key omitted when empty. No stored parameters: applying is a navigation and the server
     * expands.
     *
     * @param  array<string, mixed>  $state  The expanded state.
     * @param  array<string, mixed>  $requested  The raw request slice.
     * @return array<string, mixed>
     */
    private function savedViewProps(array $state, array $requested): array
    {
        if (! $this->hasSavedViews()) {
            return [];
        }

        $views = array_map(
            fn (SavedView $view): array => $this->savedViewItem($view),
            array_values(array_filter(
                $this->registeredSavedConfigurations(),
                static fn (object $configuration): bool => $configuration instanceof SavedView,
            )),
        );

        $props = [];

        if ($views !== []) {
            $props['items'] = $views;
        }

        if ($this->savedViewsSave !== null) {
            $props['save'] = $this->savedViewsSave;
        }

        if ($this->savedViewsDelete !== null) {
            $props['delete'] = $this->savedViewsDelete;
        }

        // A records() table is request-blind, so it gets the picker but no applied state.
        if ($this->records !== null) {
            return $props === [] ? [] : ['savedViews' => $props];
        }

        $requestedKey = $requested['view'] ?? null;

        if (is_string($requestedKey) && $requestedKey !== '') {
            $applied = $this->findSavedConfiguration($requestedKey);

            if ($applied instanceof SavedView) {
                $props['active'] = $applied->key();

                // Only the server knows which families the view contributed.
                foreach (array_keys($applied->storedParameters()) as $family) {
                    if (array_key_exists($family, $requested)) {
                        $props['modified'] = true;

                        break;
                    }
                }

                $drifted = $this->savedViewDrift($applied, $state, $requested);

                if ($drifted !== []) {
                    $props['unresolved'] = $drifted;
                }
            } else {
                // The view was deleted or renamed after the link was made.
                $props['unknown'] = $requestedKey;
            }
        } elseif (($default = $this->defaultSavedConfiguration()) instanceof SavedView && ! $this->requestCarriesTableState($requested)) {
            $props['active'] = $default->key();

            $drifted = $this->savedViewDrift($default, $state, $requested);

            if ($drifted !== []) {
                $props['unresolved'] = $drifted;
            }
        }

        return $props === [] ? [] : ['savedViews' => $props];
    }
}
