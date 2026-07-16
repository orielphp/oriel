<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;

/**
 * The shared contract for a table column (ADR-0011, widened by the
 * ADR-0016 amendment for ADR-0017): a column is not a node, it serializes
 * into the table node's `columns` array and formats one cell value at
 * serialization time.
 */
abstract class Column
{
    use EvaluatesClosures;

    protected ?string $label = null;

    protected bool $sortable = false;

    protected bool $searchable = false;

    protected ?Closure $formatStateUsing = null;

    protected function __construct(protected readonly string $key) {}

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Marks the column a permitted sort target. This is both the header
     * affordance and the ADR-0011 sort whitelist entry. Omitted from the wire
     * when false.
     */
    public function sortable(bool $condition = true): static
    {
        $this->sortable = $condition;

        return $this;
    }

    /**
     * Marks the column part of the table's global search (ADR-0012 D2). Like
     * sortable(), this is both the affordance and the search whitelist entry:
     * the query matches only against columns marked searchable(). Omitted from
     * the wire when false.
     */
    public function searchable(bool $condition = true): static
    {
        $this->searchable = $condition;

        return $this;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    /**
     * The column's wire object in canonical form: label is omitted when unset,
     * and sortable and searchable are omitted when false.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $column = ['key' => $this->key];

        if ($this->label !== null) {
            $column['label'] = $this->label;
        }

        if ($this->sortable) {
            $column['sortable'] = true;
        }

        if ($this->searchable) {
            $column['searchable'] = true;
        }

        return $column;
    }

    /**
     * Installs the closure that turns a raw cell value into its display
     * value (ADR-0017 D4), evaluated with `state`, `record` (a Model on the
     * query() path, an array on the records() path), and `column`. Calling
     * this, or any formatter built on top of it such as TextColumn::date(),
     * overwrites whichever was installed before: there is one slot, and the
     * most recently called formatter wins, matching Filament.
     */
    public function formatStateUsing(Closure $callback): static
    {
        $this->formatStateUsing = $callback;

        return $this;
    }

    /**
     * Turns a raw cell value into its display value. A column with no
     * formatter installed passes the value through unchanged.
     */
    public function format(mixed $value, mixed $record = null): mixed
    {
        if ($this->formatStateUsing === null) {
            return $value;
        }

        return $this->evaluate($this->formatStateUsing, [
            'state' => $value,
            'record' => $record,
            'column' => $this,
        ]);
    }
}
