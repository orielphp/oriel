<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Column;

/**
 * The table's declared columns: the base collection every other capability
 * reads to resolve a sort, a search, or the serialized row shape (ADR-0011).
 */
trait HasColumns
{
    /** @var list<Column> */
    private array $columns = [];

    private bool|Closure $reorderableColumns = false;

    /**
     * @param  array<Column>  $columns
     */
    public function columns(array $columns): static
    {
        $this->columns = array_values($columns);

        $this->guardFirstColumnIsNotSummarized();

        return $this;
    }

    /**
     * The first column may not carry a summarizer (ADR-0034 S4b, the verified v5
     * constraint): its footer cell renders the summary row's heading, and takes a
     * colspan across the leading run of summary-less columns, so there is nowhere
     * for a value to go.
     *
     * The guard's reach is honestly limited and the ADR records why. It sees the
     * DECLARED order only. A reader can hide columns or drag a summarized column
     * into first position through the ADR-0025 manager, and the server never
     * learns that happened, so the renderer degrades in that case rather than
     * dropping the author's value.
     */
    private function guardFirstColumnIsNotSummarized(): void
    {
        $first = $this->columns[0] ?? null;

        if ($first !== null && $first->hasSummarizers()) {
            throw new InvalidArgumentException(sprintf(
                'The first column "%s" cannot carry a summarizer: its footer cell renders the summary heading.',
                $first->key,
            ));
        }
    }

    /**
     * Lets the user reorder the table's columns by dragging a header grip or the
     * keyboard (ADR-0025, table-level reorder amendment). The single table-level
     * switch, mirroring Filament v5's reorderableColumns(): every column becomes
     * reorderable except those pinned with fixed(), and the fixed block sits at
     * the logical start edge. Omitted from the wire when false.
     */
    public function reorderableColumns(bool|Closure $condition = true): static
    {
        $this->reorderableColumns = $condition;

        return $this;
    }

    /**
     * Whether any column offers click-to-copy (ADR-0034 C1b). Gates the clipboard
     * chrome, read off the serialized column rather than a type check so a future
     * copyable column type is covered without touching this.
     */
    private function hasCopyableColumn(): bool
    {
        foreach ($this->columns as $column) {
            if (($column->toArray()['copyable'] ?? false) === true) {
                return true;
            }
        }

        return false;
    }

    private function hasColumn(string $key): bool
    {
        foreach ($this->columns as $column) {
            if ($column->key === $key) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether any column is toggleable (ADR-0025): a column the user may hide or
     * show. Gates the column manager chrome (the dropdown label, its reset, and
     * the toggle aria) independently of reordering, so a toggle-only table emits
     * no reorder strings and a reorder-only table emits no manager dropdown
     * chrome (ADR-0025 table-level amendment gate split).
     */
    private function hasToggleableColumn(): bool
    {
        foreach ($this->columns as $column) {
            if ($column->isToggleable) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the table opts into column reordering (ADR-0025 table-level
     * amendment). Gates the reorder chrome and the wire flag; the raw state may
     * be a Closure, so it resolves at serialization.
     */
    private function hasReorderableColumns(): bool
    {
        return (bool) $this->evaluate($this->reorderableColumns);
    }
}
