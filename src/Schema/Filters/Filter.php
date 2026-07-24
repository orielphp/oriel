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

    public function parseValue(string $raw): mixed
    {
        return $raw === '1' ? true : null;
    }

    public function defaultValue(): mixed
    {
        return $this->default === true ? true : null;
    }

    public function apply(Builder $query, mixed $value): Builder
    {
        if ($value !== true || $this->queryCallback === null) {
            return $query;
        }

        $data = ['isActive' => true];
        $result = $this->evaluate($this->queryCallback, [
            'query' => $query,
            'data' => $data,
            'state' => $data,
        ]);

        return $result instanceof Builder ? $result : $query;
    }

    public function supportsInMemory(): bool
    {
        return false;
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

        return $this->withDefaultMarker($wire);
    }
}
