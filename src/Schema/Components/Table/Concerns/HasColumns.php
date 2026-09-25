<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\Layout\Component as LayoutComponent;

/**
 * The declared columns. `$columns` is what the author declared, layout containers included; only
 * serialization reads it. `$flatColumns` is every real Column in document order; every other
 * capability reads it, so the sort and search whitelists, the row-shape boundary and anchor
 * eligibility never see a container. Any container puts the table into columns-layout mode: no
 * header row, no column manager, no reordering.
 */
trait HasColumns
{
    /** @var list<Column|LayoutComponent> */
    private array $columns = [];

    /**
     * Written at push time; read only in this trait.
     *
     * @var list<Column>
     */
    private array $declaredFlatColumns = [];

    /**
     * The declared set minus columns the author's hidden()/visible() took away this request. A
     * virtual property, because many sites read `$this->flatColumns` directly, as v5 gates each
     * equivalent on isHidden(); filtering behind the name covers them all. Resolved per read,
     * against the live request.
     *
     * @var list<Column>
     */
    private array $flatColumns {
        get => array_values(array_filter(
            $this->declaredFlatColumns,
            static fn (Column $column): bool => ! $column->isHidden(),
        ));
    }

    private bool $hasColumnsLayout = false;

    private bool|Closure $reorderableColumns = false;

    /**
     * @param  array<Column|LayoutComponent>  $columns
     */
    public function columns(array $columns): static
    {
        $this->columns = [];
        $this->hasColumnsLayout = false;
        $this->declaredFlatColumns = [];

        return $this->pushColumns($columns);
    }

    /**
     * v5's pushColumns(), and `columns()` is a reset followed by it, as in v5. For a global
     * default: `Table::configureUsing()` adding a column to every table, provided the resource's
     * columns() ran first. Divergence: a duplicate key is refused, where v5 silently replaces the
     * existing column.
     *
     * @param  array<Column|LayoutComponent>  $columns
     */
    public function pushColumns(array $columns): static
    {
        foreach (array_values($columns) as $column) {
            $this->columns[] = $column;

            if ($column instanceof LayoutComponent) {
                $this->hasColumnsLayout = true;

                foreach ($column->flatColumns() as $nested) {
                    $this->declaredFlatColumns[] = $nested;
                }

                continue;
            }

            $this->declaredFlatColumns[] = $column;
        }

        $this->guardUniqueColumnKeys();
        $this->guardLayoutColumns();
        $this->guardFirstColumnIsNotSummarized();

        return $this;
    }

    /**
     * A row is keyed by column key, so a duplicate would silently overwrite the other's value and
     * formatting. Refused in every mode.
     */
    private function guardUniqueColumnKeys(): void
    {
        $seen = [];

        // The declared set: a duplicate is an error whatever visibility says, and no request
        // exists at push time.
        foreach ($this->declaredFlatColumns as $column) {
            if (isset($seen[$column->key])) {
                throw new InvalidArgumentException(sprintf(
                    'The column key "%s" is declared twice in this table. A row is keyed by column, so the second declaration would silently replace the first.',
                    $column->key,
                ));
            }

            $seen[$column->key] = true;
        }
    }

    private function hasColumnsLayout(): bool
    {
        return $this->hasColumnsLayout;
    }

    /**
     * Every refusal of columns-layout mode, at construction: each combination v5 silently drops or
     * renders dead. Reads the declared set, since no request exists at push time.
     */
    private function guardLayoutColumns(): void
    {
        if (! $this->hasColumnsLayout) {
            return;
        }

        // A summary aligns under columns, which this mode has none of.
        foreach ($this->declaredFlatColumns as $column) {
            if ($column->hasSummarizers()) {
                throw new InvalidArgumentException(sprintf(
                    'The column "%s" carries a summarizer, but this table declares layout columns: a summary row aligns values under columns and columns-layout mode has no columns to align to. Use one or the other.',
                    $column->key,
                ));
            }
        }

        // No column manager in this mode, as in v5; v5 still draws a dead trigger.
        foreach ($this->declaredFlatColumns as $column) {
            if ($column->isToggleable) {
                throw new InvalidArgumentException(sprintf(
                    'The column "%s" is toggleable(), but this table declares layout columns: columns-layout mode initialises no column manager, so there is nothing to toggle it from.',
                    $column->key,
                ));
            }

            if ($column->isFixed) {
                throw new InvalidArgumentException(sprintf(
                    'The column "%s" is fixed(), but this table declares layout columns: columns-layout mode offers no reordering, so there is no drag for it to opt out of.',
                    $column->key,
                ));
            }
        }

        // One collapsible container per table, as in v5, which silently overwrites a second;
        // refused here.
        $collapsible = [];

        foreach ($this->layoutContainers() as $container) {
            if ($container->isCollapsible()) {
                $collapsible[] = $container;
            }
        }

        if (count($collapsible) > 1) {
            throw new InvalidArgumentException(sprintf(
                'A table supports one collapsible layout container; %d were declared. Filament silently keeps only the last, which loses the others without saying so.',
                count($collapsible),
            ));
        }
    }

    /** Gates the columns-layout sort control, as v5 gates its own on the sortable columns. */
    private function hasSortableColumn(): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column->sortable) {
                return true;
            }
        }

        return false;
    }

    private function hasCollapsibleContainer(): bool
    {
        foreach ($this->layoutContainers() as $container) {
            if ($container->isCollapsible()) {
                return true;
            }
        }

        return false;
    }

    /** Every container in the declared tree, nested ones included. */
    /** @return list<LayoutComponent> */
    private function layoutContainers(): array
    {
        $containers = [];

        foreach ($this->columns as $column) {
            if (! $column instanceof LayoutComponent) {
                continue;
            }

            foreach ($column->flatContainers() as $container) {
                $containers[] = $container;
            }
        }

        return $containers;
    }

    /**
     * The first column cannot carry a summarizer, as in v5: its footer cell holds the heading and
     * spans the leading summary-less columns. Checked on the declared order only; a reader can
     * move columns client side, and the renderer then degrades.
     */
    private function guardFirstColumnIsNotSummarized(): void
    {
        // The declared order: this runs at push time, with no request.
        $first = $this->declaredFlatColumns[0] ?? null;

        if ($first !== null && $first->hasSummarizers()) {
            throw new InvalidArgumentException(sprintf(
                'The first column "%s" cannot carry a summarizer: its footer cell renders the summary heading.',
                $first->key,
            ));
        }
    }

    /**
     * v5's reorderableColumns(): every column but fixed() ones, with the fixed block at the start
     * edge.
     */
    public function reorderableColumns(bool|Closure $condition = true): static
    {
        $this->reorderableColumns = $condition;

        return $this;
    }

    /** Read off the serialized column, so a new copyable column type needs no change here. */
    private function hasCopyableColumn(): bool
    {
        foreach ($this->flatColumns as $column) {
            if (($column->toArray()['copyable'] ?? false) === true) {
                return true;
            }
        }

        return false;
    }

    private function hasColumn(string $key): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column->key === $key) {
                return true;
            }
        }

        return false;
    }

    /** Gates the manager chrome independently of reordering. */
    private function hasToggleableColumn(): bool
    {
        // This request's set: a table whose only toggleable column is hidden today has no manager.
        foreach ($this->flatColumns as $column) {
            if ($column->isToggleable) {
                return true;
            }
        }

        return false;
    }

    /**
     * False in columns-layout mode whatever the author asked; the explicit call is refused in
     * Table::resolveProps().
     */
    private function hasReorderableColumns(): bool
    {
        return ! $this->hasColumnsLayout && (bool) $this->evaluate($this->reorderableColumns);
    }
}
