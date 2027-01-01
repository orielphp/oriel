<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * The base filter: a checkbox (or a switch under toggle()) whose application is an arbitrary query
 * closure. The closure runs at request time inside the table's resolution path, at render and at
 * bulk resolution alike, and never serializes. On the URL only `filter[name]=1` activates it.
 */
final class Filter extends BaseFilter
{
    private ?Closure $queryCallback = null;

    private bool|Closure $toggle = false;

    /**
     * The query closure, required (Table::filters() rejects a base filter without one). Evaluated
     * with v5's injection names, `query` (the Builder), `data` and `state` (the same array,
     * `['isActive' => true]`), and only while the filter is active.
     */
    public function query(Closure $callback): self
    {
        $this->queryCallback = $callback;

        return $this;
    }

    /** Renders the control as a switch instead of a checkbox. Presentation only. */
    public function toggle(bool|Closure $condition = true): self
    {
        $this->toggle = $condition;

        return $this;
    }

    public function hasQueryCallback(): bool
    {
        return $this->queryCallback !== null;
    }

    #[\Override]
    protected function supportsSchema(): bool
    {
        return true;
    }

    #[\Override]
    protected function parseTypedState(array $raw): mixed
    {
        return ($raw['isActive'] ?? null) === '1' ? true : null;
    }

    #[\Override]
    public function defaultValue(): mixed
    {
        if ($this->hasSchema()) {
            return $this->schemaDefaultState($this->schemaNodes());
        }

        return $this->default === true ? true : null;
    }

    #[\Override]
    protected function typedWireValue(mixed $applied): array
    {
        return $applied === true ? ['isActive' => '1'] : [];
    }

    /**
     * A schema filter's application runs whenever the filter is declared, with whatever field
     * state survived the whitelist, as in v5: `apply()` gates on `$data['isActive'] ?? true` and a
     * custom schema supplies no `isActive`, so the closure runs and guards its own blanks. A
     * starting value belongs on the field's default(), where the reader sees it and can clear it.
     */
    #[\Override]
    public function appliesWhenAbsent(): bool
    {
        return $this->hasSchema();
    }

    #[\Override]
    public function apply(Builder $query, mixed $value): Builder
    {
        if ($this->queryCallback === null) {
            return $query;
        }

        if ($this->hasSchema()) {
            /** @var array<string, mixed> $data */
            $data = is_array($value) ? $value : [];

            return $this->evaluateBuilder($this->queryCallback, [
                'query' => $query,
                'data' => $data,
                'state' => $data,
            ], $query, sprintf('query() filter "%s"', $this->name));
        }

        if ($value !== true) {
            return $query;
        }

        $data = ['isActive' => true];

        return $this->evaluateBuilder($this->queryCallback, [
            'query' => $query,
            'data' => $data,
            'state' => $data,
        ], $query, sprintf('query() filter "%s"', $this->name));
    }

    #[\Override]
    public function supportsInMemory(): bool
    {
        return false;
    }

    /** The typed state the query closure is handed too, v5's `['isActive' => true]`. */
    #[\Override]
    protected function indicatorState(mixed $applied): array
    {
        return $this->hasSchema() ? parent::indicatorState($applied) : ['isActive' => $applied === true];
    }

    /**
     * The label alone while active, and nothing for a filter carrying its own schema, which v5
     * leaves to `indicateUsing()`.
     */
    #[\Override]
    protected function defaultIndicators(mixed $applied, array $state): array
    {
        if ($this->hasSchema() || $applied !== true) {
            return [];
        }

        $indicator = $this->resolvedIndicator($state);

        return [$indicator instanceof Indicator ? $indicator : Indicator::make($indicator)];
    }

    #[\Override]
    public function toArray(): array
    {
        $wire = [
            'name' => $this->name,
            'label' => $this->resolvedLabel(),
            'type' => 'base',
        ];

        if ((bool) $this->evaluate($this->toggle)) {
            $wire['toggle'] = true;
        }

        // A schema replaces the built-in control, so the type stays `base` and the client branches
        // on the schema's presence.
        if ($this->hasSchema()) {
            $nodes = $this->schemaNodes();
            $wire['schema'] = $nodes;

            if ($this->schemaDefaultState($nodes) !== null) {
                $wire['hasDefault'] = true;
            }
        }

        return $this->withSharedWire($wire);
    }
}
