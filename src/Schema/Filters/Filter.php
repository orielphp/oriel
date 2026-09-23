<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * The base filter (ADR-0030 D1): a checkbox (or switch, under toggle()) whose
 * application is an arbitrary query closure. The closure is a request-time
 * closure, the third closure category: it runs inside the table's resolution
 * path every time the application reconstructs the table for a request, at
 * render and at bulk resolution alike, and it never serializes. On the URL only
 * the literal `filter[name]=1` activates it.
 */
final class Filter extends BaseFilter
{
    private ?Closure $queryCallback = null;

    private bool $toggle = false;

    /**
     * The query closure, required (Table::filters() rejects a base filter
     * without one). Evaluated with the Filament v5 injection names: `query`
     * (the Builder), `data` and `state` (the same array, `['isActive' => true]`),
     * and only when the filter is active.
     */
    public function query(Closure $callback): self
    {
        $this->queryCallback = $callback;

        return $this;
    }

    /**
     * Renders the control as a switch instead of a checkbox (Filament's
     * toggle()). Presentation only.
     */
    public function toggle(bool $condition = true): self
    {
        $this->toggle = $condition;

        return $this;
    }

    public function hasQueryCallback(): bool
    {
        return $this->queryCallback !== null;
    }

    protected function supportsSchema(): bool
    {
        return true;
    }

    protected function parseTypedState(array $raw): mixed
    {
        return ($raw['isActive'] ?? null) === '1' ? true : null;
    }

    public function defaultValue(): mixed
    {
        return $this->default === true ? true : null;
    }

    protected function typedWireValue(mixed $applied): array
    {
        return $applied === true ? ['isActive' => '1'] : [];
    }

    /**
     * A schema filter's application runs whenever the filter is declared, with
     * whatever field state survived the whitelist, which is v5's reading:
     * `apply()` gates on `$data['isActive'] ?? true` and a custom schema supplies
     * no `isActive`, so the closure runs and guards its own blanks
     * (`packages/tables/src/Filters/Concerns/InteractsWithTableQuery.php:19-40`,
     * v5.7.5). That is strictly more expressive than gating it, and it is what
     * makes "when from is blank, use a default range" writable.
     */
    public function appliesWhenAbsent(): bool
    {
        return $this->hasSchema();
    }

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

    public function supportsInMemory(): bool
    {
        return false;
    }

    /** The typed state the query closure is handed too, v5's `['isActive' => true]`. */
    protected function indicatorState(mixed $applied): array
    {
        return $this->hasSchema() ? parent::indicatorState($applied) : ['isActive' => $applied === true];
    }

    /**
     * v5's: the label alone while active, and nothing for a filter carrying its
     * own schema, which v5 leaves to `indicateUsing()` (`Filter.php:17-29`).
     */
    protected function defaultIndicators(mixed $applied, array $state): array
    {
        if ($this->hasSchema() || $applied !== true) {
            return [];
        }

        $indicator = $this->resolvedIndicator($state);

        return [$indicator instanceof Indicator ? $indicator : Indicator::make($indicator)];
    }

    public function matchesRecord(array $record, mixed $value): bool
    {
        return true;
    }

    public function toArray(): array
    {
        $wire = [
            'name' => $this->name,
            'label' => $this->resolvedLabel(),
            'type' => 'base',
        ];

        if ($this->toggle) {
            $wire['toggle'] = true;
        }

        // A schema replaces the built-in control, so the type discriminator stays
        // `base` and the client branches on the schema's presence: the filter is
        // still a base filter whose application is a closure (ADR-0051 D1).
        if ($this->hasSchema()) {
            $wire['schema'] = $this->schemaNodes();
        }

        return $this->withDefaultMarker($wire);
    }
}
