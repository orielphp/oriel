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
 * An entry that renders its child schema once per item of a collection-valued
 * attribute (ADR-0036 E3/E5), the infolist sibling of a form Repeater, made
 * cheap by having no errors to route back to an item across a reorder: it is
 * read only.
 *
 * THE SERVER EXPANDS IT. A resolved node carries NO raw item state; instead
 * `children` becomes one Stack per item, each holding the declared child
 * entries CLONED and resolved against that item. The renderer stays dumb and
 * the ADR-0036 E5 no-leak property holds trivially, because every value on the
 * wire was named by an entry, never shipped as a template plus raw per-item
 * state.
 *
 * The expansion happens inside resolveProps(), not toNode(). A node nested
 * anywhere in a tree (which is every real use: an entry always sits inside an
 * Infolist) is serialized by Component's private toNodeGuarded()/toNodes()
 * pair, which calls a child's toNodeGuarded() directly rather than its public
 * toNode(), so a toNode() override here would simply never run except for a
 * standalone top-level call (verified against Component's own source: the
 * static toNodes() helper invokes `$component->toNodeGuarded($ancestors)`, not
 * `$component->toNode()`). resolveProps() is the one hook toNodeGuarded calls
 * polymorphically before it reads this entry's children, and reads them again
 * only AFTER resolveProps() returns, so swapping the declared per-item schema
 * for the resolved Stacks there, as a deliberate side effect, is what makes the
 * expansion take effect at any depth. It is recomputed fresh from the declared
 * template on every call, never from a previous call's Stacks, which is what
 * keeps a second serialization of the same instance byte identical to the
 * first.
 */
final class RepeatableEntry extends Entry
{
    /**
     * The declared per-item schema. Held separately from Component's own
     * inherited $children (routed here through the schema() override below)
     * rather than through it directly, because these are a TEMPLATE: each is
     * resolved fresh against a different item's state for every item, never
     * against this entry's own record. Keeping them out of
     * componentChildren()/subtreeComponents() is equally deliberate: an
     * Infolist hands every descendant Entry its own record before
     * serializing, and a template entry is not that entry, it is cloned once
     * per item first.
     *
     * @var list<Component>
     */
    private array $itemSchema = [];

    /**
     * The column headings that turn the per-item stacks into table rows
     * (ADR-0036 amendment 2026-07-29). Null is the stacked rendering this entry
     * has always had; a list switches the presentation and nothing else.
     *
     * @var list<TableColumn>|Closure|null
     */
    private array|Closure|null $tableColumns = null;

    /** The item grid width, or null for the one-per-row default (ADR-0049). */
    private ?int $gridColumns = null;

    /**
     * Whether each item draws as its own card. NULL means the author never said,
     * which is distinct from an explicit contained(true): the guard against
     * pairing it with table() must fire only on a deliberate call, while the
     * wire default stays true (ADR-0049 D8).
     */
    private ?bool $contained = null;

    protected function type(): string
    {
        return 'repeatable-entry';
    }

    /**
     * The child entries to render once per item, Filament-style.
     *
     * @param  array<Component>  $components
     */
    public function schema(array $components): static
    {
        $this->itemSchema = array_values($components);

        return $this;
    }

    /**
     * Render the items as table ROWS under column headings rather than as
     * stacked label/value pairs, mirroring Filament v5's
     * `RepeatableEntry::table([TableColumn::make(...)])`.
     *
     * IT IS A PRESENTATION PROP, NOT A TABLE. There is no sorting, no
     * searching, no selection, no pagination, no per-row identity and no state
     * of any kind, because there is nothing here to sort or select: the rows
     * are this entry's item schema already expanded server side, and the whole
     * subtree is read only. v5's own rendering is the same admission, an inline
     * HTML table with no Livewire or Alpine binding anywhere in it. Nothing on
     * this class offers those verbs, so there is no confusable to refuse; what
     * IS refused is the one way v5 lets this go quietly wrong, below.
     *
     * Columns pair with the item schema BY POSITION, as in v5: the nth child
     * entry of every item lands under the nth heading. A cell whose entry has
     * no state to show draws that entry's own placeholder, which is the same
     * empty rendering it would have drawn stacked.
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
     * Lays the items out in a grid of N columns rather than one per row,
     * matching Filament v5's grid(). One column is the default, which is the
     * stacked rendering, so it is omitted from the wire.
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
     * Draws each item as its own contained card, matching Filament v5's
     * contained(), which likewise defaults to TRUE.
     *
     * BREAKING, and elected as such at ADR-0049 D8. Oriel's repeatable has
     * always drawn plain rows separated by a rule, which is neither of v5's two
     * states; adopting v5's default reshapes every existing repeatable into
     * cards. `contained(false)` is the opt-out and reaches the plain rows again.
     * Because TRUE is now the wire default, canonical minimisation omits it and
     * emits only the explicit `contained: false`.
     */
    public function contained(bool $condition = true): static
    {
        $this->contained = $condition;

        $this->guardItemLayout();

        return $this;
    }

    /**
     * grid() and contained() tune the ITEM LAYOUT, and table() replaces it
     * outright with rows under headings. v5 accepts the pairing and then never
     * reaches the grid/contained code path at all, because its
     * toEmbeddedHtml() early-returns into the table branch
     * (RepeatableEntry.php:104-106, verified at v5.7.5). Oriel refuses rather
     * than accepting configuration it will discard, which is the same call
     * ADR-0036's amendment made about v5's silently truncated column pairing.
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

        // Component's own schema(), reached past this class's override above,
        // so the real (inherited) children toNodeGuarded reads next are the
        // freshly resolved Stacks, never last call's.
        parent::schema($stacks);

        $props = parent::resolveProps();

        // The item state lives entirely in the expanded children; a
        // repeatable entry names no scalar or structured value of its own.
        unset($props['value']);

        $tableColumns = $this->resolveTableColumns();

        if ($tableColumns !== []) {
            $props['tableColumns'] = $tableColumns;

            return $props;
        }

        if ($this->gridColumns !== null && $this->gridColumns > 1) {
            $props['grid'] = $this->gridColumns;
        }

        // TRUE is the wire default (ADR-0049 D8), so canonical minimisation
        // omits it and only the explicit opt-out crosses.
        if ($this->contained === false) {
            $props['contained'] = false;
        }

        return $props;
    }

    /**
     * The headings, resolved and guarded.
     *
     * THE ONE REFUSAL, and it is a parity-as-floor departure. v5 pairs cells to
     * columns positionally and then SILENTLY DISCARDS every child entry past
     * `count($tableColumns)`: adding a third entry to the item schema of a
     * two-column table makes that entry vanish from the page with no error
     * anywhere. That is precisely the kind of thing an author discovers by
     * debugging, so a mismatch throws here and names both counts. An empty
     * array is refused for the same reason rather than treated as "no table":
     * `table([])` reads as a request that produced nothing, and the way to ask
     * for the stacked rendering is to not call this at all.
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
     * The collection-valued attribute normalised to a plain list. Anything
     * that is not list-shaped (null, a scalar, an associative array meant for
     * KeyValueEntry instead) has no items to repeat, so it becomes an empty
     * list rather than throwing, and an empty list swaps in no Stacks at all,
     * so no `children` key is emitted (canonical minimisation).
     *
     * @return list<mixed>
     */
    private function resolveItems(): array
    {
        $state = $this->resolveState();

        $items = match (true) {
            $state instanceof Collection => $state->values()->all(),
            is_array($state) => $state,
            default => [],
        };

        return array_values($items);
    }

    /**
     * CLONES the declared per-item entries so the template itself is never
     * mutated: the same clones never survive into the next item or the next
     * serialization.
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
