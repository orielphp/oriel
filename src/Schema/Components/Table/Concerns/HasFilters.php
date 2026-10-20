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
 * Only a declared filter key carrying a per-type whitelisted value is applied; anything else is
 * dropped. The exception is a QueryBuilder filter, whose parser throws InvalidRuleTree (a 422) on
 * an unknown constraint, operator or option, so anything resolving stored state (saved views) must
 * contain that throw.
 */
trait HasFilters
{
    /** @var list<BaseFilter> */
    private array $declaredFilters = [];

    /**
     * The declared set minus filters the author's hidden()/visible() took away this request, so a
     * hidden filter draws nothing, applies nothing and its parameter is dropped like an undeclared
     * one. Virtual, as HasColumns' `$flatColumns` is, so every site reading `$this->filters`
     * filters behind the name.
     *
     * @var list<BaseFilter>
     */
    private array $filters {
        get => array_values(array_filter(
            $this->declaredFilters,
            static fn (BaseFilter $filter): bool => $filter->isVisible(),
        ));
    }

    /** Deferred behind Apply by default, as in v5. */
    private bool|Closure $deferFilters = true;

    /** The renderer's default glyph; the icon is minimised against it. */
    private const string FILTERS_TRIGGER_ICON = 'list-filter';

    private ?Closure $modifyFiltersTriggerUsing = null;

    private Closure|string|null $modifyFiltersApplyUsing = null;

    private Closure|string|null $modifyFiltersResetUsing = null;

    private Closure|string|null $modifyFiltersRemoveAllUsing = null;

    private bool|Closure $hiddenFilterIndicators = false;

    /**
     * Unset means Header, shared with the column manager's reset. Null so a modal table can refuse
     * the setter.
     */
    private FiltersResetPosition|Closure|null $filtersResetPosition = null;

    /** v5's default: a search or filter change drops the selection. */
    private bool|Closure $deselectAllRecordsWhenFiltered = true;

    /**
     * Each filter applies itself; registration checks each one's invariants.
     *
     * @param  array<BaseFilter>  $filters
     */
    public function filters(array $filters): static
    {
        foreach ($filters as $filter) {
            $this->assertValidFilter($filter);
        }

        $this->declaredFilters = array_values($filters);

        return $this;
    }

    public function deferFilters(bool|Closure $condition = true): static
    {
        $this->deferFilters = $condition;

        return $this;
    }

    /**
     * v5's name and closure shape; its colour and footer actions are refused, as on
     * ColumnManagerTrigger.
     */
    public function filtersTriggerAction(?Closure $callback): static
    {
        $this->modifyFiltersTriggerUsing = $callback;

        return $this;
    }

    /**
     * Label only: v5's other levers are Action variants, and the button exists only under deferred
     * filters in both. Takes the replacement text, or a closure that receives the default and
     * returns it.
     */
    public function filtersApplyAction(Closure|string|null $callback): static
    {
        self::assertLabelText('filtersApplyAction', $callback);

        $this->modifyFiltersApplyUsing = $callback;

        return $this;
    }

    /** Label only, as filtersApplyAction(): v5's other levers are Action variants. */
    public function filtersResetAction(Closure|string|null $callback): static
    {
        self::assertLabelText('filtersResetAction', $callback);

        $this->modifyFiltersResetUsing = $callback;

        return $this;
    }

    /**
     * Renames the control only: v5's also clears the search terms, which Oriel's clear-all
     * deliberately does not.
     */
    public function filtersRemoveAllAction(Closure|string|null $callback): static
    {
        self::assertLabelText('filtersRemoveAllAction', $callback);

        $this->modifyFiltersRemoveAllUsing = $callback;

        return $this;
    }

    /**
     * Beside the heading by default, or next to Apply under Footer. Refused with the modal layout,
     * where v5 always puts it in the footer.
     */
    public function filtersResetActionPosition(FiltersResetPosition|Closure|null $position): static
    {
        $this->filtersResetPosition = $position;

        return $this;
    }

    /**
     * Narrower than v5's, which also hides search and column-search indicators (not chips here).
     * The trigger's count is unaffected.
     */
    public function hiddenFilterIndicators(bool|Closure $condition = true): static
    {
        $this->hiddenFilterIndicators = $condition;

        return $this;
    }

    /**
     * A replaced label overwrites its key in place; the icon travels only when changed, the flag
     * only when true, the position only as Footer.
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

        foreach (['filtersApply' => $this->modifyFiltersApplyUsing, 'filtersReset' => $this->modifyFiltersResetUsing, 'clearFilters' => $this->modifyFiltersRemoveAllUsing] as $key => $callback) {
            if ($callback === null) {
                continue;
            }

            $labels[$key] = $this->resolvedChromeLabel($callback, $key);
        }

        if ((bool) $this->evaluate($this->hiddenFilterIndicators)) {
            $props['hiddenFilterIndicators'] = true;
        }

        if ($this->filtersResetPosition !== null && $this->resolvedFiltersLayout() === FiltersLayout::Modal) {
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

    private static function assertLabelText(string $setter, Closure|string|null $callback): void
    {
        if ($callback === '') {
            throw new InvalidArgumentException(sprintf('%s() takes the replacement text, and an empty string would draw a control with no label. Pass the text, or null to keep the default.', $setter));
        }
    }

    /**
     * A string is the replacement; a closure receives the resolved default and returns it.
     *
     * @param  Closure(string): mixed|string  $callback
     */
    private function resolvedChromeLabel(Closure|string $callback, string $key): string
    {
        [$chromeKey, $setter] = match ($key) {
            'filtersApply' => ['tables.filters_apply', 'filtersApplyAction'],
            'filtersReset' => ['tables.filters_reset', 'filtersResetAction'],
            default => ['tables.clear_filters', 'filtersRemoveAllAction'],
        };

        $resolved = $callback instanceof Closure ? $callback($this->chrome($chromeKey)) : $callback;

        if (! is_string($resolved) || $resolved === '') {
            throw new InvalidArgumentException(sprintf(
                'A %s() closure returns the replacement label as a string; it returned %s. The control can honour a label and nothing else, so there is nothing else to return.',
                $setter,
                get_debug_type($resolved),
            ));
        }

        return $resolved;
    }

    private function isDeferredFilters(): bool
    {
        return (bool) $this->evaluate($this->deferFilters);
    }

    /**
     * v5's name and default. Travels positively as `keepSelectionWhenFiltered: true`, because Vue
     * coerces an absent boolean prop to false.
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
     * Refused without a checkbox column; checked at serialization, since the setters come in
     * either order.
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

    /** Gates the filter combobox chrome. */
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
     * A base filter needs its query closure, a multiple() select refuses option values containing
     * the comma the URL reserves, and relationship() excludes declared options.
     */
    private function assertValidFilter(BaseFilter $filter): void
    {
        // Only once the source is known: a records() closure applies base filters itself, as v5's
        // custom-data filters do. An earlier call is rechecked at serialization.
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

    /** The guard above, rerun once the source is certain. */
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
     * Once, before anything serializes. On a records() table a relationship filter has no model
     * and fails loudly.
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

            // A query builder reaching relations needs the model too: for its picker options and
            // for resolving submitted related keys.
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
     * A `filter[key]` counts only when the key is declared and its field-keyed state passes the
     * filter's vocabulary; anything else is dropped. Absence takes the default; `filter[key]=` (a
     * string) means explicitly cleared. A scalar `filter[status]=active` is not field-keyed and is
     * dropped.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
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
     * Returns the builder so rendering and resolution share one applier. A ternary with a custom
     * blank branch applies even when unset.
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
     * The in-memory twin for a records() source; a closure or relationship filter needs a Builder,
     * so it fails loudly here.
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
