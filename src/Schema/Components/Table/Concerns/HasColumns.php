<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\Layout\Component as LayoutComponent;
use Oriel\Oriel\Schema\Component;

/**
 * The declared columns. `$columns` is what the author declared, layout containers included; only
 * serialization reads it. `$flatColumns` is every real Column in document order; every other
 * capability reads it, so the sort and search whitelists, the row-shape boundary and anchor
 * eligibility never see a container. Any container puts the table into columns-layout mode: no
 * header row, no column manager, no reordering. A ColumnGroup is neither: its members are ordinary
 * flat columns, and the group itself only heads them.
 */
trait HasColumns
{
    /** @var list<Column|LayoutComponent|ColumnGroup> */
    private array $columns = [];

    /** @var list<ColumnGroup> */
    private array $columnGroups = [];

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
     * @param  array<Column|LayoutComponent|ColumnGroup>  $columns
     */
    public function columns(array $columns): static
    {
        $this->columns = [];
        $this->columnGroups = [];
        $this->hasColumnsLayout = false;
        $this->declaredFlatColumns = [];

        return $this->pushColumns($columns);
    }

    /**
     * `columns()` is a reset followed by this, as in v5. A push inside `Table::configureUsing()`
     * runs inside make(), before the table's own columns() resets the set, so it survives only on a
     * table that never calls columns(), as in v5. A duplicate key is refused.
     *
     * @param  array<Column|LayoutComponent|ColumnGroup>  $columns
     */
    public function pushColumns(array $columns): static
    {
        foreach (array_values($columns) as $column) {
            $this->columns[] = $column;

            if ($column instanceof ColumnGroup) {
                $this->columnGroups[] = $column;

                foreach ($column->getColumns() as $member) {
                    $this->declaredFlatColumns[] = $member;
                }

                continue;
            }

            if ($column instanceof Column && $column->getGroup() !== null) {
                throw new InvalidArgumentException(sprintf(
                    'The column "%s" carries a group() but is not declared inside it. A group heads the columns it holds, so declare the column in ColumnGroup::make(\'%s\', [...]) instead.',
                    $column->key,
                    $column->getGroup()->getLabel(),
                ));
            }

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
        $this->guardColumnGroups();

        return $this;
    }

    /**
     * A group heads a contiguous run of columns, so an empty declaration, which heads nothing, is
     * refused. Beside layout columns it is refused outright, as a layout table draws no header row
     * for it to sit in.
     */
    private function guardColumnGroups(): void
    {
        foreach ($this->columnGroups as $group) {
            $members = $group->getColumns();

            if ($members === []) {
                throw new InvalidArgumentException(sprintf('The column group "%s" declares no columns, so it would head nothing. Give it its columns, or drop it.', $group->getLabel()));
            }

            if ($this->hasColumnsLayout) {
                throw new InvalidArgumentException(sprintf('The column group "%s" sits beside layout columns, but a group heads columns in a header row and a layout table has no header row. Use one or the other.', $group->getLabel()));
            }
        }
    }

    /**
     * Only where fixed() takes effect: on a reorderable table, over the members this request
     * serializes. So it runs at serialization, when both are known.
     */
    private function guardColumnGroupFixedBlocks(): void
    {
        if (! $this->hasReorderableColumns()) {
            return;
        }

        foreach ($this->columnGroups as $group) {
            $members = array_filter($group->getColumns(), static fn (Column $column): bool => ! $column->isHidden());
            $fixed = array_filter($members, static fn (Column $column): bool => $column->isFixed);

            if ($fixed !== [] && count($fixed) !== count($members)) {
                throw new InvalidArgumentException(sprintf('The column group "%s" fixes some of its columns and not others. A fixed() column pins to the start edge, which would split the group, so mark every member fixed() or none.', $group->getLabel()));
            }
        }
    }

    /**
     * The `columnGroups` prop: each group naming the members this request serializes, a group the
     * author emptied left out, and the key absent when no group remains.
     *
     * @return list<array<string, mixed>>
     */
    private function columnGroupsProp(): array
    {
        return array_values(array_filter(array_map(
            static fn (ColumnGroup $group): ?array => $group->toArray(),
            $this->columnGroups,
        )));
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
     * Every refusal of columns-layout mode, at construction: each combination that would be
     * silently dropped or render dead. Reads the declared set, since no request exists at push
     * time.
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

        // A footer cell sits under its column, which this mode has none of.
        foreach ($this->declaredFlatColumns as $column) {
            if ($column->hasFooter()) {
                throw new InvalidArgumentException(sprintf(
                    'The column "%s" carries a footer(), but this table declares layout columns: the footer row draws a cell under each column and columns-layout mode has no columns to sit under. Use one or the other.',
                    $column->key,
                ));
            }
        }

        // No column manager in this mode, as in v5.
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

            if ($column->isRowHeader || $column->isSticky) {
                throw new InvalidArgumentException(sprintf(
                    'The column "%s" is rowHeader() or sticky(), but this table declares layout columns: columns-layout mode draws no table cell to head a row and nothing to scroll sideways.',
                    $column->key,
                ));
            }

            if ($column->declaresCellChromeAttributes()) {
                throw new InvalidArgumentException(sprintf(
                    'The column "%s" sets extraHeaderAttributes() or extraCellAttributes(), but this table declares layout columns: columns-layout mode draws no heading row and no table cell, so the attributes would reach nothing.',
                    $column->key,
                ));
            }
        }

        // One collapsible container per table, as in v5; a second is refused.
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

    /** Gates the columns-layout sort control, as in v5. */
    private function hasSortableColumn(): bool
    {
        return array_any($this->flatColumns, static fn (Column $column): bool => $column->sortable);
    }

    private function hasCollapsibleContainer(): bool
    {
        return array_any($this->layoutContainers(), static fn (LayoutComponent $container): bool => $container->isCollapsible());
    }

    /**
     * Every container in the declared tree, nested ones included.
     *
     * @return list<LayoutComponent>
     */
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
     * Every column but fixed() ones, with the fixed block at the start edge.
     */
    public function reorderableColumns(bool|Closure $condition = true): static
    {
        $this->reorderableColumns = $condition;

        return $this;
    }

    /** Read off the serialized column, so a new copyable column type needs no change here. */
    private function hasCopyableColumn(): bool
    {
        return array_any($this->flatColumns, static fn (Column $column): bool => ($column->toArray()['copyable'] ?? false) === true);
    }

    private function hasColumn(string $key): bool
    {
        return array_any($this->flatColumns, static fn (Column $column): bool => $column->key === $key);
    }

    /** Gates the manager chrome independently of reordering. */
    private function hasToggleableColumn(): bool
    {
        // This request's set: a table whose only toggleable column is hidden today has no manager.
        return array_any($this->flatColumns, static fn (Column $column): bool => $column->isToggleable);
    }

    private function hasColumnManager(): bool
    {
        return $this->hasToggleableColumn() || $this->hasReorderableColumns();
    }

    /**
     * False in columns-layout mode whatever the author asked; the explicit call is refused in
     * Table::resolveProps().
     */
    private function hasReorderableColumns(): bool
    {
        return ! $this->hasColumnsLayout && (bool) $this->evaluate($this->reorderableColumns);
    }

    /**
     * The regions' nodes and the footers of the columns drawn this request, so every walk that
     * reaches a region (the call route, the nested keys, visibility, the page's table lookups)
     * reaches a column footer too. A hidden column leaves the wire, so its footer leaves the walks.
     *
     * @return list<Component>
     */
    #[\Override]
    protected function slotComponents(): array
    {
        $this->adoptColumnFooters();

        return [...parent::slotComponents(), ...array_merge(...array_map(static fn (Column $column): array => $column->footerComponents(), $this->flatColumns))];
    }

    /**
     * A footer component is held by this table as a region's is, so a disabled container above the
     * table reaches it. Adopted when read, because a column has no table: footer() may run before
     * or after columns(), and the table may reach its own container later still.
     */
    private function adoptColumnFooters(): void
    {
        $this->adopt(array_merge(...array_map(static fn (Column $column): array => $column->footerComponents(), $this->declaredFlatColumns)));
    }
}
