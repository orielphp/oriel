<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Configurations\FiltersTrigger;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\FiltersResetPosition;
use Oriel\Oriel\Schema\Filters\BaseFilter;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * The filter vocabulary (ADR-0012 D3, broadened by ADR-0030): the filter
 * collection, the registration guards, and the request resolution and query
 * application. Only a declared filter key carrying a per-type whitelisted
 * value is ever applied.
 *
 * CORRECTED 2026-08-21 (ADR-0069): this said "everything else is ignored rather
 * than thrown", and that is true of every filter type except ONE. A QueryBuilder
 * filter's `parseTypedState()` throws `InvalidRuleTree`, a 422, on a rule naming a
 * constraint, operator or option it does not recognise (ADR-0054 D2, deliberately
 * stricter than v5), and `resolveFilters()` below has no catch. The distinction
 * matters to anything that resolves state it did not receive from a live client:
 * ADR-0069's view expansion has to contain that throw, because a stored rule tree
 * for a since-removed constraint would otherwise 422 a page load.
 */
trait HasFilters
{
    /** @var list<BaseFilter> */
    private array $filters = [];

    /**
     * Filters apply deferred behind an Apply button by default (ADR-0030 D5,
     * matching Filament v5); deferFilters(false) opts a table back into live
     * application.
     */
    private bool $deferFilters = true;

    /** The renderer's own default glyph, which the icon is minimized against. */
    private const string FILTERS_TRIGGER_ICON = 'list-filter';

    private ?Closure $modifyFiltersTriggerUsing = null;

    private ?Closure $modifyFiltersApplyUsing = null;

    private ?Closure $modifyFiltersRemoveAllUsing = null;

    private bool|Closure $hiddenFilterIndicators = false;

    /**
     * Unset means v5's Header, which the column manager's reset shares
     * (ADR-0097). Null rather than Header so a modal table can refuse the
     * setter: v5's modal draws the reset in its footer whatever this says.
     */
    private FiltersResetPosition|Closure|null $filtersResetPosition = null;

    /**
     * v5's default, and Oriel's only mode until the ADR-0040 amendment: a
     * search or filter change drops the selection.
     */
    private bool|Closure $deselectAllRecordsWhenFiltered = true;

    /**
     * The filter vocabulary. Each filter's application is its own (ADR-0030):
     * select equality or whereIn, ternary column mappings, a base filter's
     * request-time query closure. Registration validates each filter's
     * construction invariants (ADR-0016).
     *
     * @param  array<BaseFilter>  $filters
     */
    public function filters(array $filters): static
    {
        foreach ($filters as $filter) {
            $this->assertValidFilter($filter);
        }

        $this->filters = array_values($filters);

        return $this;
    }

    public function deferFilters(bool $condition = true): static
    {
        $this->deferFilters = $condition;

        return $this;
    }

    /**
     * Customises the filters trigger's label and icon (ADR-0094), following v5's
     * name and v5's single-argument closure shape.
     *
     * The third instance of a pattern with two shipped precedents, and the
     * carrier says why an `Action` is not available here. v5's own member also
     * carries a colour and two footer actions; both are refused on the ground
     * `ColumnManagerTrigger` already records.
     */
    public function filtersTriggerAction(?Closure $callback): static
    {
        $this->modifyFiltersTriggerUsing = $callback;

        return $this;
    }

    /**
     * Replaces the Apply button's word (v5's `filtersApplyAction()`). LABEL
     * ONLY, and the narrowing is structural rather than a shortcut: v5's member
     * is an Action whose other levers are `->link()`/`->button()` variants, the
     * surfaceless-Action problem ADR-0071 D1 settled, and the button only exists
     * under deferred filters in both frameworks — v5 gates its own on
     * `visible($this->hasDeferredFilters())`, which Oriel already honours by
     * emitting the string only then.
     */
    public function filtersApplyAction(?Closure $callback): static
    {
        $this->modifyFiltersApplyUsing = $callback;

        return $this;
    }

    /**
     * Replaces the clear-all control's word (v5's `filtersRemoveAllAction()`).
     *
     * RECORDED, NOT PORTED: v5's executor also resets the search term and every
     * column search (`tables/src/Concerns/HasFilters.php:136-137` at v5.8.4),
     * and ADR-0012 A2 deliberately refused that — "the clear all control on the
     * chip row clears filters only and leaves the search term in place". This
     * renames the control; it does not widen what it does.
     */
    public function filtersRemoveAllAction(?Closure $callback): static
    {
        $this->modifyFiltersRemoveAllUsing = $callback;

        return $this;
    }

    /**
     * Where the filter form's reset sits, v5's `filtersResetActionPosition()`:
     * beside the form's heading by default, or beneath the controls next to
     * Apply under `Footer` (ADR-0097). Refused with `FiltersLayout::Modal`,
     * where v5 puts the reset in the modal footer after Apply regardless, so
     * the setting would do nothing.
     */
    public function filtersResetActionPosition(FiltersResetPosition|Closure|null $position): static
    {
        $this->filtersResetPosition = $position;

        return $this;
    }

    /**
     * Suppresses the active-filter chip row (v5's `hiddenFilterIndicators()`).
     *
     * NARROWER THAN v5's, and the row says so. v5's flag hides three sources at
     * once — the search indicator, the column-search indicators and the
     * per-filter ones — and Oriel has only the third, because ADR-0012 A2
     * deliberately made the search term not a chip. It also leaves the trigger's
     * active count alone, which is client-derived here and is a separate member
     * of v5's own.
     */
    public function hiddenFilterIndicators(bool|Closure $condition = true): static
    {
        $this->hiddenFilterIndicators = $condition;

        return $this;
    }

    /**
     * The three chrome overrides plus the indicator flag and the reset
     * position, in canonical form: a replaced label overwrites its translation
     * key in place, the icon rides the layout block only when it moved off the
     * default, the flag rides only when true, and the position only as Footer.
     *
     * @return array{labels: array<string, string>, props: array<string, mixed>}
     */
    private function filterChromeOverrides(): array
    {
        $labels = [];
        $props = [];

        $trigger = $this->resolveFiltersTrigger();

        if ($trigger !== null) {
            $labels['filters'] = $trigger->resolvedLabel();

            if ($trigger->resolvedIcon() !== self::FILTERS_TRIGGER_ICON) {
                $props['filtersTriggerIcon'] = $trigger->resolvedIcon();
            }
        }

        foreach (['filtersApply' => $this->modifyFiltersApplyUsing, 'clearFilters' => $this->modifyFiltersRemoveAllUsing] as $key => $callback) {
            if ($callback === null) {
                continue;
            }

            $labels[$key] = $this->resolvedChromeLabel($callback, $key);
        }

        if ((bool) $this->evaluate($this->hiddenFilterIndicators)) {
            $props['hiddenFilterIndicators'] = true;
        }

        if ($this->filtersResetPosition !== null && $this->filtersLayout === FiltersLayout::Modal) {
            throw new InvalidArgumentException('filtersResetActionPosition() has no effect on FiltersLayout::Modal: the modal draws its reset in its own footer, after Apply, which is where Filament puts it too. Drop the call, or choose a layout that reads it.');
        }

        $reset = $this->evaluate($this->filtersResetPosition);

        if ($reset instanceof FiltersResetPosition && $reset !== FiltersResetPosition::Header) {
            $props['filtersResetPosition'] = $reset->value;
        }

        return ['labels' => $labels, 'props' => $props];
    }

    private function resolveFiltersTrigger(): ?FiltersTrigger
    {
        if ($this->modifyFiltersTriggerUsing === null) {
            return null;
        }

        $resolved = ($this->modifyFiltersTriggerUsing)(
            FiltersTrigger::make($this->chrome('tables.filters'), self::FILTERS_TRIGGER_ICON),
        );

        if (! $resolved instanceof FiltersTrigger) {
            throw new InvalidArgumentException(sprintf(
                'A filtersTriggerAction() closure returns the trigger it was given, modified; it returned %s. The trigger can honour a label() and an icon() and nothing else, so there is nothing else to return.',
                get_debug_type($resolved),
            ));
        }

        return $resolved;
    }

    /**
     * The two label-only controls share one resolver, because a control that can
     * honour exactly one thing has nothing to carry it in: the closure is handed
     * the resolved default string and returns the replacement.
     *
     * @param  Closure(string): mixed  $callback
     */
    private function resolvedChromeLabel(Closure $callback, string $key): string
    {
        $default = $this->chrome($key === 'filtersApply' ? 'tables.filters_apply' : 'tables.clear_filters');
        $resolved = $callback($default);

        if (! is_string($resolved) || $resolved === '') {
            throw new InvalidArgumentException(sprintf(
                'A %s() closure returns the replacement label as a string; it returned %s. The control can honour a label and nothing else, so there is nothing else to return.',
                $key === 'filtersApply' ? 'filtersApplyAction' : 'filtersRemoveAllAction',
                get_debug_type($resolved),
            ));
        }

        return $resolved;
    }

    private function isDeferredFilters(): bool
    {
        return $this->deferFilters;
    }

    /**
     * Keep the selection when the search or a filter changes (ADR-0040 T2,
     * shipped in its 2026-07-27 amendment). v5 spells this the same way and
     * defaults it the same way, on the same concern; Oriel had only the default.
     *
     * The reader is the renderer, which drops the selection on a query-state
     * change. Only the non-default rides the wire, and it rides POSITIVELY as
     * `keepSelectionWhenFiltered: true` rather than as a false-valued mirror of
     * the setter's name. That is forced by the substrate, not a taste call: the
     * table's renderer declares its wire props through `defineProps`, and Vue
     * coerces an ABSENT boolean prop to `false`, so a `deselectAllWhenFiltered`
     * prop would read as an opt-out on every table that never asked for one. The
     * `closeByClickingAway: false` precedent does not transfer, because that
     * flag rides inside a nested modal object rather than through defineProps.
     */
    public function deselectAllRecordsWhenFiltered(bool|Closure $condition = true): static
    {
        $this->deselectAllRecordsWhenFiltered = $condition;

        return $this;
    }

    private function deselectsAllRecordsWhenFiltered(): bool
    {
        return (bool) $this->evaluate($this->deselectAllRecordsWhenFiltered);
    }

    /**
     * The flag preserves a selection, so a table with no checkbox column has
     * nothing for it to preserve and the call is author misuse rather than a
     * harmless no-op. Checked at serialization, because selectable() and this
     * may be declared in either order.
     *
     * @return array<string, mixed>
     */
    private function filterSelectionProps(): array
    {
        if ($this->deselectsAllRecordsWhenFiltered()) {
            return [];
        }

        if (! $this->isSelectionEnabled()) {
            throw new InvalidArgumentException('deselectAllRecordsWhenFiltered(false) preserves a selection across a filter change, but this table enables no selection, so there is no selection to preserve. Declare selectable() or a bulk action, or drop the call.');
        }

        return ['keepSelectionWhenFiltered' => true];
    }

    /**
     * Whether any filter renders the combobox control (ADR-0031 D7), which is
     * what gates the filter combobox chrome in the translations bag.
     */
    private function hasSearchableFilter(): bool
    {
        foreach ($this->filters as $filter) {
            if ($filter instanceof SelectFilter && $filter->isSearchable()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The registration-time guards (ADR-0030): a base filter requires its query
     * closure, a multiple() select rejects option values containing the comma
     * the URL convention reserves, and relationship() excludes declared
     * options.
     */
    private function assertValidFilter(BaseFilter $filter): void
    {
        // Only once the source is known to apply filters itself. A records()
        // closure applies them (ADR-0100 D3), so there a base filter declares no
        // query, as v5's custom-data filters do; a filters() call made before any
        // source is checked again at serialization.
        if ($filter instanceof Filter && ! $filter->hasQueryCallback() && ($this->query !== null || $this->records !== null)) {
            throw new InvalidArgumentException(sprintf('The filter "%s" requires a query() closure.', $filter->name()));
        }

        if (! $filter instanceof SelectFilter) {
            return;
        }

        if ($filter->hasRelationship() && $filter->hasDeclaredOptions()) {
            throw new InvalidArgumentException(sprintf('The filter "%s" takes either relationship() or options(), never both.', $filter->name()));
        }
    }

    /**
     * The registration guard above, run again where the source is certain: a
     * filters() call can precede query() or records(), and only a records()
     * closure applies a base filter without a query closure of its own.
     */
    private function assertBaseFiltersHaveQueries(): void
    {
        if ($this->dataSource !== null) {
            return;
        }

        foreach ($this->filters as $filter) {
            if ($filter instanceof Filter && ! $filter->hasQueryCallback()) {
                throw new InvalidArgumentException(sprintf('The filter "%s" requires a query() closure.', $filter->name()));
            }
        }
    }

    /**
     * Resolves relationship-backed options from the table's model, once, before
     * any filter serializes or resolves a request value (ADR-0030 D4). A
     * relationship filter on a records() table is an authoring bug and fails
     * loudly, since there is no model to resolve against.
     */
    private function prepareFilters(): void
    {
        foreach ($this->filters as $filter) {
            if ($filter instanceof SelectFilter && $filter->hasRelationship()) {
                if ($this->query === null) {
                    throw new InvalidArgumentException(sprintf('The relationship filter "%s" requires a query() data source.', $filter->name()));
                }

                $filter->resolveRelationshipOptions($this->query->getModel());
            }

            // ADR-0054 slice 2. A query builder whose constraints reach a
            // RELATION needs the same model for the same reason, and needs it
            // at the same moment: its picker options are resolved from the
            // related table at serialization, and its boundary resolves a
            // submitted related key against that model's relation on the way
            // in. Both authoring doors arrive through ruleBuilders().
            foreach ($filter->ruleBuilders() as $ruleBuilder) {
                if (! $ruleBuilder->needsModel()) {
                    continue;
                }

                if ($this->query === null) {
                    throw new InvalidArgumentException(sprintf('The query builder filter "%s" declares a relationship constraint, which requires a query() data source.', $filter->name()));
                }

                $ruleBuilder->bindModel($this->query->getModel());
            }
        }
    }

    /**
     * The applied filter values, keyed by filter name. A `filter[key]` parameter
     * is honored only when the key names a declared filter and its FIELD-KEYED
     * state passes that filter's own vocabulary (ADR-0012 D3, ADR-0030 D2,
     * reshaped by ADR-0051 D1): both whitelists live here, and anything else is
     * dropped rather than passed to the query.
     *
     * Absence falls back to the filter's default; a present-but-empty parameter
     * (`filter[key]=`, a string rather than an array) reads as explicitly cleared
     * and overrides it. Explicit-clear stays at the FILTER level rather than
     * moving onto a field, because an empty array has no URL form (ADR-0051 D4a).
     *
     * A pre-ADR-0051 scalar parameter (`filter[status]=active`) is not an array,
     * so it is dropped and the filter falls back to its default. That is the
     * BREAKING cost the maintainer elected: an old bookmark stops applying its
     * filter rather than applying a wrong one, and the ADR-0011 D3 boundary
     * dropping what it cannot whitelist is the same reading as always.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     * @return array<string, mixed>
     */
    private function resolveFilters(array $state): array
    {
        $this->prepareFilters();

        $raw = $state['filter'] ?? null;

        if (! is_array($raw)) {
            $raw = [];
        }

        $applied = [];

        foreach ($this->filters as $filter) {
            $parameter = $raw[$filter->name()] ?? null;

            if ($parameter === '') {
                continue;
            }

            $value = is_array($parameter) ? $filter->parseState($parameter) : null;
            $value ??= $filter->defaultValue();

            if ($value !== null) {
                $applied[$filter->name()] = $value;
            }
        }

        return $applied;
    }

    /**
     * The (mutated) builder is returned so rendering and the ADR-0022 resolution
     * API share one applier without a by-reference parameter. A ternary with a
     * custom blank branch participates even when unset (ADR-0030 D3).
     *
     * @param  Builder<covariant Model>  $query
     * @param  array<string, mixed>  $applied
     * @return Builder<covariant Model>
     */
    private function applyFilters(Builder $query, array $applied): Builder
    {
        foreach ($this->filters as $filter) {
            if (array_key_exists($filter->name(), $applied)) {
                $query = $filter->apply($query, $applied[$filter->name()]);
            } elseif ($filter->appliesWhenAbsent()) {
                $query = $filter->apply($query, null);
            }
        }

        return $query;
    }

    /**
     * The in-memory twin of applyFilters for a records() array source (ADR-0022
     * D2, per-type per ADR-0030 D7). A closure-backed or relationship-backed
     * filter is Builder-bound, so an array table that declares one fails loudly
     * at resolution rather than silently over-matching.
     *
     * @param  array<string, mixed>  $record
     * @param  array<string, mixed>  $applied
     */
    private function recordMatchesFilters(array $record, array $applied): bool
    {
        foreach ($this->filters as $filter) {
            if (! $filter->supportsInMemory()) {
                throw new InvalidArgumentException(sprintf('The filter "%s" cannot resolve in memory: a query-closure or relationship filter requires a query() data source.', $filter->name()));
            }

            if (! array_key_exists($filter->name(), $applied)) {
                continue;
            }

            if (! $filter->matchesRecord($record, $applied[$filter->name()])) {
                return false;
            }
        }

        return true;
    }
}
