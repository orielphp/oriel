<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Closure;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Entries\RepeatableEntry\TableColumn;

/**
 * An entry that renders its child schema once per item of a collection-valued attribute, the
 * read-only infolist sibling of a Repeater.
 *
 * The server expands it. A resolved node carries no raw item state: `children` becomes one Stack
 * per item, each holding the declared child entries cloned and resolved against that item, so
 * every value on the wire was named by an entry.
 *
 * The expansion happens in resolveProps(), not toNode(): a nested node is serialized by
 * Component's private toNodeGuarded() and toNodes(), which call a child's toNodeGuarded()
 * directly, so a toNode() override would run only for a standalone top-level call. resolveProps()
 * is the one hook toNodeGuarded() calls polymorphically before reading this entry's children, so
 * swapping the declared per-item schema for the resolved Stacks there takes effect at any depth.
 * It is recomputed from the declared template on every call, so a second serialization is
 * byte-identical to the first.
 */
final class RepeatableEntry extends Entry
{
    /**
     * The declared per-item schema, held apart from the inherited $children because these are a
     * template, resolved afresh against each item's state and never against this entry's own
     * record. Keeping them out of componentChildren() and subtreeComponents() matters too: an
     * Infolist hands every descendant Entry its own record, and a template entry is cloned per
     * item first.
     *
     * @var list<Component>
     */
    private array $itemSchema = [];

    /**
     * The column headings that turn the per-item stacks into table rows. Null is the stacked
     * rendering; a list switches the presentation and nothing else.
     *
     * @var list<TableColumn>|Closure|null
     */
    private array|Closure|null $tableColumns = null;

    private ?int $gridColumns = null;

    /**
     * Whether each item draws as its own card. Null means the author never said, distinct from
     * contained(true): the guard against pairing it with table() fires only on a deliberate call,
     * while the wire default stays true.
     */
    private ?bool $contained = null;

    protected function type(): string
    {
        return 'repeatable-entry';
    }

    /**
     * The declared per-item schema, for the checks that walk what a page draws. Not a child, and
     * not a place a reactive modal's path can run through.
     *
     * @internal
     *
     * @return list<Component>
     */
    public function itemTemplate(): array
    {
        return $this->itemSchema;
    }

    /**
     * The child entries to render once per item.
     *
     * @param  array<Component>  $components
     */
    public function schema(array $components): static
    {
        $this->itemSchema = array_values($components);

        return $this;
    }

    /**
     * Renders the items as table rows under column headings rather than stacked label and value
     * pairs, v5's `RepeatableEntry::table([TableColumn::make(...)])`.
     *
     * A presentation prop, not a table: no sorting, searching, selection, pagination, row identity
     * or state, since the rows are the item schema expanded server side and read-only. v5's
     * rendering is the same, an inline HTML table with no Livewire or Alpine binding.
     *
     * Columns pair with the item schema by position, as in v5: the nth child entry of every item
     * lands under the nth heading. A cell whose entry has no state draws that entry's placeholder.
     *
     * @param  array<TableColumn>|Closure|null  $columns
     */
    public function table(array|Closure|null $columns): static
    {
        $this->tableColumns = is_array($columns) ? array_values($columns) : $columns;

        $this->guardItemLayout();

        return $this;
    }

    /**
     * Lays the items out in a grid of N columns, v5's grid(). One column, the stacked rendering,
     * is the default and is omitted.
     */
    public function grid(int $columns = 2): static
    {
        if ($columns < 1) {
            throw new InvalidArgumentException(sprintf(
                'The grid on the repeatable entry "%s" must be at least 1 column, got %d.',
                $this->stateKey(),
                $columns,
            ));
        }

        $this->gridColumns = $columns;

        $this->guardItemLayout();

        return $this;
    }

    /**
     * Draws each item as its own contained card, v5's contained(), which defaults to true.
     * `contained(false)` draws plain rows separated by a rule. True is the wire default, so only
     * an explicit `contained: false` is emitted.
     */
    public function contained(bool $condition = true): static
    {
        $this->contained = $condition;

        $this->guardItemLayout();

        return $this;
    }

    /**
     * grid() and contained() tune the item layout, and table() replaces it with rows under
     * headings. v5 accepts the pairing and never reaches the grid or contained path, because its
     * render early-returns into the table branch; Oriel refuses configuration it would discard.
     */
    private function guardItemLayout(): void
    {
        if ($this->tableColumns === null) {
            return;
        }

        $set = match (true) {
            $this->gridColumns !== null => 'grid()',
            $this->contained !== null => 'contained()',
            default => null,
        };

        if ($set !== null) {
            throw new InvalidArgumentException(sprintf(
                'The repeatable entry "%s" sets both table() and %s; table() replaces the item layout entirely, so the two cannot both apply.',
                $this->stateKey(),
                $set,
            ));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $stacks = array_map(
            fn (mixed $item): Component => Stack::make()->schema($this->cloneItemSchemaFor($item)),
            $this->resolveItems(),
        );

        // Component's own schema(), past this class's override, so the inherited children
        // toNodeGuarded() reads next are the freshly resolved Stacks.
        parent::schema($stacks);

        $props = parent::resolveProps();

        // The item state lives entirely in the expanded children; a repeatable entry has no value
        // of its own.
        unset($props['value']);

        $tableColumns = $this->resolveTableColumns();

        if ($tableColumns !== []) {
            $props['tableColumns'] = $tableColumns;

            return $props;
        }

        if ($this->gridColumns !== null && $this->gridColumns > 1) {
            $props['grid'] = $this->gridColumns;
        }

        // True is the wire default, so only the explicit opt-out crosses.
        if ($this->contained === false) {
            $props['contained'] = false;
        }

        return $props;
    }

    /**
     * The headings, resolved and guarded. v5 pairs cells to columns positionally and silently
     * discards every child entry past `count($tableColumns)`, so a third entry in a two-column
     * table vanishes with no error. A mismatch throws here and names both counts. An empty array
     * is refused too: `table([])` reads as a request that produced nothing, and the stacked
     * rendering is asked for by not calling this.
     *
     * @return list<array<string, mixed>>
     */
    private function resolveTableColumns(): array
    {
        $columns = $this->evaluate($this->tableColumns);

        if ($columns === null) {
            return [];
        }

        if (! is_array($columns) || $columns === []) {
            throw new InvalidArgumentException(sprintf(
                'The repeatable entry [%s] calls table() with no columns. Pass one TableColumn per child entry, or drop the call to keep the stacked rendering.',
                $this->name,
            ));
        }

        $resolved = [];

        foreach (array_values($columns) as $column) {
            if (! $column instanceof TableColumn) {
                throw new InvalidArgumentException(sprintf(
                    'The repeatable entry [%s] passed a [%s] to table(), which takes TableColumn instances.',
                    $this->name,
                    get_debug_type($column),
                ));
            }

            $resolved[] = $column;
        }

        if (count($resolved) !== count($this->itemSchema)) {
            throw new InvalidArgumentException(sprintf(
                'The repeatable entry [%s] declares %d table column(s) for %d child entr%s. They pair by position, so a mismatch would silently drop the extras, which is what Filament v5 does and what this refuses.',
                $this->name,
                count($resolved),
                count($this->itemSchema),
                count($this->itemSchema) === 1 ? 'y' : 'ies',
            ));
        }

        return array_map(
            static fn (TableColumn $column): array => $column->toArray(),
            $resolved,
        );
    }

    /**
     * The collection-valued attribute as a plain list. Anything not list-shaped (null, a scalar,
     * an associative array meant for KeyValueEntry) has no items, so it becomes an empty list, and
     * an empty list emits no `children` key.
     *
     * @return list<mixed>
     */
    private function resolveItems(): array
    {
        $state = $this->resolveState();

        $items = match (true) {
            $state instanceof Collection => $state->values()->all(),
            is_array($state) && array_is_list($state) => $state,
            default => [],
        };

        return array_values($items);
    }

    /**
     * Clones the declared per-item entries so the template is never mutated and no clone survives
     * into the next item or serialization.
     *
     * @return list<Component>
     */
    private function cloneItemSchemaFor(mixed $item): array
    {
        return array_map(static function (Component $child) use ($item): Component {
            $clone = clone $child;

            if ($clone instanceof Entry) {
                $clone->record($item);
            }

            return $clone;
        }, $this->itemSchema);
    }
}
