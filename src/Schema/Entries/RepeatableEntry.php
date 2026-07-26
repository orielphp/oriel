<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Illuminate\Support\Collection;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Stack;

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

        return $props;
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
