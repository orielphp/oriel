<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\Layout\Component as LayoutComponent;

/**
 * The table's declared columns: the base collection every other capability
 * reads to resolve a sort, a search, or the serialized row shape (ADR-0011).
 *
 * Since ADR-0034 L1 the declared list may also hold LAYOUT CONTAINERS, and the
 * distinction between the two lists here is load bearing:
 *
 *  - `$columns` is what the author DECLARED, containers and all. Only
 *    serialization reads it, because only serialization renders the tree.
 *  - `$flatColumns` is every real Column in document order, containers
 *    flattened away. EVERY other capability reads this one, which is L2's
 *    "children are the unit" made structural: a sort whitelist, a search
 *    whitelist, the ADR-0011 D3 row-shape boundary, and ADR-0033 anchor
 *    eligibility cannot accidentally see a container, because they are never
 *    handed the list that has one in it.
 *
 * Declaring any container puts the table into columns-layout mode, a second
 * rendering mode with no header row, no column manager, and no reordering.
 */
trait HasColumns
{
    /** @var list<Column|LayoutComponent> */
    private array $columns = [];

    /** @var list<Column> */
    private array $flatColumns = [];

    private bool $hasColumnsLayout = false;

    private bool|Closure $reorderableColumns = false;

    /**
     * @param  array<Column|LayoutComponent>  $columns
     */
    public function columns(array $columns): static
    {
        $this->columns = [];
        $this->hasColumnsLayout = false;
        $this->flatColumns = [];

        return $this->pushColumns($columns);
    }

    /**
     * Append to the declared column set rather than replacing it (v5's
     * `pushColumns()`, ADR-0071).
     *
     * The decomposition follows v5's own: `columns()` there is a reset followed
     * by a `pushColumns()` call, so the append path IS the insertion path and
     * there is only ever one of them (`Table/Concerns/HasColumns.php:42-50`,
     * v5.7.6). Its use case is a global default: `Table::configureUsing()` in a
     * service provider can add a `created_at` column to every table without a
     * resource's own `columns()` call clobbering it, PROVIDED the resource's
     * call runs first, since `columns()` resets. That ordering is v5's too.
     *
     * ONE DIVERGENCE, and it is deliberate. v5 keys its column set by name and
     * a pushed column silently REPLACES an existing one with the same name,
     * which is the shape most likely to surprise: a global push would quietly
     * take over a column an author configured by hand. Oriel keeps
     * `guardUniqueColumnKeys()` and refuses the collision instead. The escape
     * hatch is the same call that already exists, `columns()`, which resets
     * first and so can restate the whole set on purpose.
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
                    $this->flatColumns[] = $nested;
                }

                continue;
            }

            $this->flatColumns[] = $column;
        }

        $this->guardUniqueColumnKeys();
        $this->guardLayoutColumns();
        $this->guardFirstColumnIsNotSummarized();

        return $this;
    }

    /**
     * A row is a MAP keyed by column key, so two columns sharing a key silently
     * overwrite each other and the loser's formatting vanishes. Found in the
     * playground demo, where a duplicated created_at replaced "12 minutes ago"
     * with an absolute timestamp and nothing said so.
     *
     * Widened from columns-layout mode to EVERY table (2026-07-26, ADR-0034
     * amendment). The hazard is identical in a headed table; only its visibility
     * differs, since a header row shows two identical headers where a layout
     * tree hides the collision entirely. "Visible if you happen to look" is not
     * a guarantee, and two rendering modes disagreeing about what is legal is
     * its own trap.
     */
    private function guardUniqueColumnKeys(): void
    {
        $seen = [];

        foreach ($this->flatColumns as $column) {
            if (isset($seen[$column->key])) {
                throw new InvalidArgumentException(sprintf(
                    'The column key "%s" is declared twice in this table. A row is keyed by column, so the second declaration would silently replace the first.',
                    $column->key,
                ));
            }

            $seen[$column->key] = true;
        }
    }

    /** Whether the table renders in columns-layout mode (ADR-0034 L1). */
    private function hasColumnsLayout(): bool
    {
        return $this->hasColumnsLayout;
    }

    /**
     * Every refusal columns-layout mode carries (ADR-0034 L1/L2). Each one is a
     * combination v5 either silently drops or renders as a dead control, and
     * each is refused at construction per the ADR-0016 convention rather than
     * discarded at render time where nobody sees it.
     */
    private function guardLayoutColumns(): void
    {
        if (! $this->hasColumnsLayout) {
            return;
        }

        // A summary row aligns values under columns. Columns-layout mode has no
        // column geometry to align to, so the two cannot coexist in one table
        // (L1 consequence 1). Refused rather than silently dropping whichever
        // was declared second.
        foreach ($this->flatColumns as $column) {
            if ($column->hasSummarizers()) {
                throw new InvalidArgumentException(sprintf(
                    'The column "%s" carries a summarizer, but this table declares layout columns: a summary row aligns values under columns and columns-layout mode has no columns to align to. Use one or the other.',
                    $column->key,
                ));
            }
        }

        // The column manager is never initialised in columns-layout mode, which
        // is v5's own behaviour. v5 then still renders its trigger button, wired
        // to state it never seeded; Oriel refuses the author's call instead, so
        // nobody ships a control that silently does nothing.
        foreach ($this->flatColumns as $column) {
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

        // v5 supports exactly one collapsible container per table: its
        // pushColumns() assigns to a single slot, so a second ->collapsible()
        // silently overwrites the first. Oriel refuses the second. (Oriel now
        // has a pushColumns() of its own, ADR-0071, which appends rather than
        // assigning to slots and so cannot reproduce that particular loss.)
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

    /**
     * Whether any column is a permitted sort target. Gates the columns-layout
     * sort control (ADR-0034 L1), the way v5 gates its own on
     * count($sortableColumns): the header that normally carries the affordance
     * does not exist in this mode, so this select pair is the whole of it.
     */
    private function hasSortableColumn(): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column->sortable) {
                return true;
            }
        }

        return false;
    }

    /** Whether the tree declares the one collapsible container (ADR-0034 L1). */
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
        $first = $this->flatColumns[0] ?? null;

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

    /**
     * Whether any column is toggleable (ADR-0025): a column the user may hide or
     * show. Gates the column manager chrome (the dropdown label, its reset, and
     * the toggle aria) independently of reordering, so a toggle-only table emits
     * no reorder strings and a reorder-only table emits no manager dropdown
     * chrome (ADR-0025 table-level amendment gate split).
     */
    private function hasToggleableColumn(): bool
    {
        foreach ($this->flatColumns as $column) {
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
     *
     * Columns-layout mode initialises no manager, so reordering is off there by
     * construction and this reports false regardless of what the author asked
     * for. The author's explicit call is refused at serialization rather than
     * quietly answered no; see Table::resolveProps().
     */
    private function hasReorderableColumns(): bool
    {
        return ! $this->hasColumnsLayout && (bool) $this->evaluate($this->reorderableColumns);
    }
}
