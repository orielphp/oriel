<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\HasSavedConfigurations;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\QueryBuilder\InvalidRuleTree;

/**
 * Saved views: the table's half of the named-configuration mechanism (ADR-0069).
 *
 * The shared plumbing (the collection, the endpoint pair, the authorization
 * boundary) lives in `HasSavedConfigurations`, which knows nothing about tables.
 * Everything here is table-shaped and would mean nothing to a second consumer:
 * the CAPTURE, the EXPANSION of an applied view, and the DRIFT contract.
 *
 * THE APPLY MECHANISM, and the as-built refinement of D1 that matters most. A
 * view is applied by navigating to `?view=<key>` and the SERVER expands it into
 * table state, rather than the client writing the stored parameters onto the URL
 * itself. D1 elected "applied by navigation" and this is still exactly that (the
 * same `navigate()` call with the same `dropPrefixes`), but moving the expansion
 * to the server buys four things that the client-side spelling could not:
 *
 * 1. IT CONTAINS THE ONE THROWER. Six of the eight state families drop an
 *    unresolvable value silently, but the QueryBuilder filter throws
 *    `InvalidRuleTree`, a real 422, and `resolveFilters()` has no catch. Had the
 *    stored parameters gone onto the URL, a view holding a rule tree for a
 *    constraint the author has since removed would 422 the PAGE LOAD. A 422'd
 *    page is a broken page, not a degraded view. Expanding server side gives that
 *    one family a single place to be caught, on a path that exists only for
 *    expansion, instead of a conditional catch inside the ordinary render.
 * 2. A shared link tracks the view. `?view=q3-finalists` still means the view
 *    after the view is edited, where a link holding an expanded copy would mean
 *    what the view used to be.
 * 3. THE PARAMETERS NEVER REACH THE CLIENT. Nothing hands the renderer a stored
 *    parameter string to navigate on, which matters because the renderer has no
 *    URL scheme allow-list at any site today (the security audit's L1).
 * 4. The default view becomes expressible in the same mechanism: no view named
 *    and no table state at all means the arrival state is the default view's.
 *
 * THE EXPANSION IS SEEDING, NOT OVERRIDING. A family present in the request wins
 * over the view's stored value for that family, so a reader who applies a view
 * and then changes one filter keeps the view's sort and gets their own filter,
 * and the picker reports the view as modified rather than pretending it is clean.
 * The explicit-clear form (`filter[name]=`) is a present key, so clearing a
 * filter the view sets works the way clearing anything else does (ADR-0051 D4a).
 *
 * WHERE THE EXPANSION HOOKS IN is the property that keeps this honest: it runs
 * inside `tableState()`, the ONE place a table's request state is read (ADR-0037
 * T1). So render and resolution see the same expanded state, and a bulk action
 * riding `?view=<key>` on its URL (ADR-0022) resolves the same matching set the
 * reader was looking at, with no second code path and nothing to keep in step.
 */
trait HasSavedViews
{
    use HasSavedConfigurations;

    /**
     * The logical parameter families a request can carry for this table. It is
     * the capture list plus the three a view never stores, and it is what the
     * client drops before applying a view and what "the request carries state of
     * its own" is measured against.
     *
     * @var list<string>
     */
    public const array STATE_PARAMETERS = ['sort', 'group', 'search', 'column_search', 'filter', 'per_page', 'page', 'reordering', 'view'];

    /** @var array<string, mixed>|null */
    private ?array $savedViewsSave = null;

    /** @var array<string, mixed>|null */
    private ?array $savedViewsDelete = null;

    /**
     * The views the application loaded from its own storage, for this reader and
     * this table.
     *
     * Oriel never stores one. The application owns the model, the migration, the
     * routes and the Gate, exactly as it owns the write for the cell edit
     * (ADR-0033), the reorder (ADR-0055) and the non-navigating save (ADR-0068).
     * What Oriel owns is the wire, the picker, the capture and the boundary.
     *
     * @param  array<SavedView>  $views
     */
    public function savedViews(array $views): static
    {
        $this->registerSavedConfigurations($views);

        return $this;
    }

    /**
     * Declares where saving a view posts. The client sends the reader's label
     * and, when the view is to carry column state, their column state, with the
     * table's live query string riding along on the URL (ADR-0022) so the server
     * captures what the reader is actually looking at.
     */
    public function saveViewUsing(string $url, string $method = 'post'): static
    {
        $this->savedViewsSave = $this->configurationEndpoint($url, $method, 'post', 'save');

        return $this;
    }

    /**
     * Declares where deleting a view goes. `{key}` in the URL is substituted with
     * the view's own key by the client, the same placeholder convention a modal
     * prefill URL uses (ADR-0021).
     */
    public function deleteViewUsing(string $url, string $method = 'delete'): static
    {
        if (! str_contains($url, '{key}')) {
            throw new InvalidArgumentException('A view delete URL needs a {key} placeholder, because it has to name which view is being deleted.');
        }

        $this->savedViewsDelete = $this->configurationEndpoint($url, $method, 'delete', 'delete');

        return $this;
    }

    /**
     * States who may save or delete a view on this table. Evaluated server side
     * inside the boundary, receiving `$viewer`, `$configuration` (the view being
     * deleted, or null when one is being created) and `$request`.
     *
     * ANYTHING OTHER THAN A LITERAL `true` REFUSES (ADR-0068 D3).
     */
    public function authorizeSavedViewsUsing(Closure $callback): static
    {
        $this->declareSavedConfigurationAuthorization($callback);

        return $this;
    }

    /**
     * States that saving and deleting a view on this table needs no check, for a
     * surface where that is genuinely true.
     *
     * This exists so that OMISSION IS NOT A DECISION: a table declaring
     * `saveViewUsing()` and neither of these refuses to serialize.
     */
    public function savedViewsWithoutAuthorization(): static
    {
        $this->waiveSavedConfigurationAuthorization();

        return $this;
    }

    /**
     * Refuses at SERIALIZATION rather than at the first write, which is where
     * ADR-0068 D3 put the same guard and for the same reason: an author learns
     * that they never said who may save when they load the page, not when a
     * reader clicks the button.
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
     * Authorizes saving a view and returns exactly what may be stored: the
     * canonical captured parameters, and the bounded column state when the
     * client sent any. The fourth member of the `validateEdit()` /
     * `validateReorder()` / `validateSave()` family, and shaped like all three.
     * It refuses, or it hands back what to persist, and the APPLICATION'S
     * controller does the storing.
     *
     * AUTHORIZATION FIRST, before the body or the query string is read, so an
     * unauthorized reader learns nothing about what the table would have
     * captured.
     *
     * THE LABEL IS NOT VALIDATED HERE, and that is ADR-0005 rather than an
     * omission: the application's FormRequest is the sole validation authority
     * for a form, and a view's name is ordinary user input with ordinary rules.
     * What core owns is the part an application cannot get right on its own,
     * which is turning the live request into a canonical, whitelisted state.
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
     * Authorizes deleting a view and returns the view being deleted.
     *
     * The view is resolved from the table's OWN registered list rather than from
     * the key alone, which is the ADR-0068 D2 reasoning applied here: the client
     * names a key, and the server decides what that key refers to. A key naming
     * nothing this table serves refuses, so one table's delete endpoint cannot be
     * pointed at another's view.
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
     * This table's raw request slice, before any view expansion. The capture has
     * to read the raw slice rather than the expanded one, or saving a view while
     * another view is applied would capture the applied view's own parameters
     * plus the reader's edits, which is what the reader is looking at and so is
     * exactly right. Both readings are defensible; this one takes the EXPANDED
     * state deliberately, because a reader who applies "Q3 finalists", narrows it
     * and saves expects the narrowed view rather than only their one edit.
     *
     * @return array<string, mixed>
     */
    private function requestParameters(Request $request): array
    {
        return $this->tableState($request);
    }

    /**
     * The canonical capture: the table's RESOLVED state, in the logical spelling
     * the client's URL writer uses.
     *
     * Capturing through the resolvers rather than off the raw query string is the
     * property that makes the whole feature safe by construction. A parameter
     * naming a column that is not sortable, a filter nobody declared, an option
     * outside a filter's vocabulary or a page size the author never offered
     * cannot be STORED in the first place, because it never survives resolution.
     * So drift can only ever arise from a schema change AFTER a view was saved,
     * never from a crafted save request, and there is no second serializer for the
     * two paths to disagree about.
     *
     * The resolved value is stored rather than only the reader's explicit
     * choices, which pins a view: a view saved while the table's `defaultSort()`
     * was one thing keeps that sort when the author later changes the default.
     * That is the faithful reading of "the view I saved".
     *
     * Keys are sorted so two captures of the same state compare equal
     * regardless of the order the request happened to carry them in, which is
     * what the drift comparison below relies on.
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

        // Grouping needs BOTH resolvers, and the reason is a distinction
        // `resolveGrouping()` deliberately collapses: it answers null both for a
        // table nobody grouped and for one the reader explicitly UNGROUPED, since
        // either way there is no group to apply. A capture has to tell those
        // apart, because storing nothing means "this view says nothing about
        // grouping" while storing the empty string means "this view is ungrouped",
        // which is the same distinction the client's own writer makes and the same
        // one `requestedGrouping()` exists to preserve.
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

        ksort($captured);

        return $captured;
    }

    /**
     * The filter half of a capture, in the FIELD-KEYED wire spelling every filter
     * type answers in (ADR-0051 D1), so the stored shape is the shape the client
     * would have written and no per-type knowledge lives here.
     *
     * The one catch site in the feature. Six families drop an unresolvable value,
     * but a QueryBuilder filter throws `InvalidRuleTree` (422) on a rule naming a
     * constraint, operator or option it no longer recognises. During a CAPTURE
     * that can only happen if the reader is looking at a page that is already
     * broken, and during an EXPANSION it is exactly the drift case, so both go
     * through here and neither can 422 a page load.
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
     * Bounds the column state a client sent against the columns this table
     * actually declares.
     *
     * A key naming no column is DROPPED rather than refusing the whole save, and
     * this is a deliberate departure from `validateSave()`'s refuse-whole posture
     * on the same kind of check. The reason is which bodies an honest client can
     * produce, which is the same test ADR-0068 applied to reach the opposite
     * answer there. A reader's column state lives in their own localStorage and
     * may legitimately predate a column being renamed or removed; the column
     * manager itself already drops such a key on load rather than choking on it
     * (ADR-0025, sanitized on load). Refusing would make saving a view impossible
     * for any reader whose stored chrome is slightly stale, which is a large
     * ordinary population rather than an attacker.
     *
     * @param  array<mixed>  $columns
     * @return array{order: list<string>, hidden: list<string>}
     */
    private function boundColumnState(array $columns): array
    {
        $declared = array_map(static fn (object $column): string => $column->key, $this->flatColumns);

        $clean = static function (mixed $keys) use ($declared): array {
            if (! is_array($keys)) {
                return [];
            }

            $kept = [];

            foreach ($keys as $key) {
                if (is_string($key) && in_array($key, $declared, true) && ! in_array($key, $kept, true)) {
                    $kept[] = $key;
                }
            }

            return $kept;
        };

        return [
            'order' => $clean($columns['order'] ?? null),
            'hidden' => $clean($columns['hidden'] ?? null),
        ];
    }

    /**
     * Expands an applied view into table state, and it is called from
     * `tableState()` so nothing downstream can miss it.
     *
     * Three cases, in this order. A `view` parameter naming a view this table
     * serves seeds that view's parameters. A `view` parameter naming nothing is
     * left alone, and the miss is reported rather than silently falling back to
     * the default view, because a reader who asked for a specific view should not
     * quietly be given a different one. And a request carrying no table state at
     * all takes the default view when one exists, which is the arrival state that
     * ships in place of session persistence (D5).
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
            // Seeding, not overriding: the request's own value for a family wins,
            // which is what makes a view modifiable in place.
            if (! array_key_exists($family, $seeded)) {
                $seeded[$family] = $value;
            }
        }

        // THE CONTAINMENT, and it has to be HERE rather than only in the capture.
        // Found by execution rather than design: catching `InvalidRuleTree` inside
        // the capture left the render path untouched, so a view holding a rule tree
        // for a removed constraint seeded the state and then 422'd the page from
        // `serializeQuery()`. The guard belongs where the view's contribution is
        // made, so nothing downstream can throw on account of it.
        //
        // It is scoped to the VIEW'S OWN contribution twice over: it runs only
        // when the request stated no filter of its own, and it drops only the key
        // the seeding just added. So the ADR-0054 D2 boundary is completely
        // unchanged for a tree a client sends directly, which is pinned by its own
        // test beside this one's.
        if (! array_key_exists('filter', $state) && array_key_exists('filter', $seeded)) {
            try {
                $this->resolveFilters($seeded);
            } catch (InvalidRuleTree) {
                unset($seeded['filter']);
            }
        }

        return $seeded;
    }

    /**
     * The view whose parameters seed this request, if any.
     *
     * @param  array<string, mixed>  $state
     */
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
     * Whether the request states any table state of its own, which is what
     * suppresses the default view. `view` is excluded because naming a view IS
     * the request's state.
     *
     * @param  array<string, mixed>  $state
     */
    private function requestCarriesTableState(array $state): bool
    {
        foreach (self::STATE_PARAMETERS as $family) {
            if ($family !== 'view' && array_key_exists($family, $state)) {
                return true;
            }
        }

        return false;
    }

    /**
     * THE DRIFT CONTRACT'S SURFACING (D2): which of an applied view's stored
     * families did not survive re-resolution.
     *
     * Computed by comparing the view's stored parameters against a fresh capture
     * of the state they expanded into. That is deliberately the SAME function the
     * save path uses, so there is no second validator to drift, and it is why the
     * comparison is exact rather than heuristic: both sides are canonical output
     * of `captureSavedViewParameters()`, with keys sorted, so a family that
     * resolved identically compares equal and anything else did not.
     *
     * It catches the partial cases too, which a presence check would miss: a
     * stored filter naming two options where one has since been retired resolves
     * to one member, differs from what was stored, and is reported.
     *
     * A family the REQUEST overrode is never reported, because the reader
     * replaced it on purpose and there is nothing drifted about that.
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
     * The wire block. Canonically minimised: every key here is omitted when it
     * has nothing to say.
     *
     * The stored parameters are NOT on it. The client needs to know which views
     * exist, which one is applied, whether it is modified, what did not resolve,
     * and the two endpoints; it never needs the parameters, because applying is a
     * navigation to `?view=<key>` and the server expands.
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
            static fn (SavedView $view): array => $view->toArray(),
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

        // A records() table is REQUEST BLIND (ADR-0011 D2): `serializeRecords()`
        // never reads `tableState()`, so no view is ever applied to its rows.
        // Claiming an active view there would be a lie the reader could see, so
        // the static source gets the picker and none of the applied state. The
        // picker is still right: clicking a view navigates, and what the
        // application serves for that URL is its own business.
        if ($this->records !== null) {
            return $props === [] ? [] : ['savedViews' => $props];
        }

        $requestedKey = $requested['view'] ?? null;

        if (is_string($requestedKey) && $requestedKey !== '') {
            $applied = $this->findSavedConfiguration($requestedKey);

            if ($applied instanceof SavedView) {
                $props['active'] = $applied->key();

                // Modified is stated rather than inferred by the client, because
                // the server is the only side that knows which families the view
                // actually contributed.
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
                // The identity itself is gone: the reader followed a link or a
                // bookmark to a view that has since been deleted or renamed.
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
