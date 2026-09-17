<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Layout;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;

/**
 * The shared base for a table layout container (ADR-0034 L1/L2).
 *
 * A container is NOT a Column and NOT a schema Component. It is deliberately
 * its own hierarchy, exactly as Filament v5 puts `Columns\Layout\Component`
 * under `ViewComponent` rather than under `Column`, and the reason is the whole
 * of L2: a container has no single attribute, so there is nothing for
 * sortable(), searchable(), toggleable(), or a row anchor to mean. Those
 * methods do not exist here, which is the strongest form of the refusal the ADR
 * asks for: the combination cannot be written, so it cannot be checked for.
 *
 * What a container DOES have is children, and children are the unit. Every
 * lookup in the table (the sort whitelist, the search whitelist, the ADR-0011 D3
 * row-shape boundary, ADR-0033 anchor eligibility) reads the FLATTENED child
 * list produced by columns(), matching v5's own `Component::getColumns()`
 * recursion. Nesting is unbounded, as it is in v5.
 *
 * Declaring any container puts the table into columns-layout mode, which is a
 * second rendering mode rather than an additive shape: there is no header row,
 * no column manager, and no reordering. ADR-0034 L1 records why Oriel mirrors
 * that rather than diverging.
 */
abstract class Component
{
    use Configurable;
    use EvaluatesClosures;

    /** @var list<Column|Component> */
    protected array $children = [];

    protected bool|Closure $collapsible = false;

    protected bool|Closure $collapsed = false;

    protected bool|Closure $grow = true;

    /**
     * The wire `type` discriminator. Containers share the discriminator column
     * cells already use (ADR-0024 D6) rather than inventing a second one; the
     * renderer tells a container from a cell by the presence of `children`, so
     * an unknown container type can be warned about and skipped rather than
     * mistaken for a column.
     */
    abstract protected function type(): string;

    /**
     * The type here is deliberately wide where every caller's is narrow. This
     * is the one place the child contract is ENFORCED, so declaring it as
     * already satisfied would make the check provably dead (PHPStan says so at
     * level 9) and leave a runtime hole for any untyped array reaching it, such
     * as one built from config or decoded from JSON. Each subclass's make()
     * keeps the narrow, documented signature.
     *
     * @param  array<mixed>  $schema
     */
    public function schema(array $schema): static
    {
        if ($schema === []) {
            throw new InvalidArgumentException(sprintf(
                'A %s container needs at least one child; an empty container renders nothing and hides the mistake.',
                $this->type(),
            ));
        }

        foreach ($schema as $child) {
            if (! $child instanceof Column && ! $child instanceof self) {
                throw new InvalidArgumentException(sprintf(
                    'A %s container takes columns and other containers; got %s.',
                    $this->type(),
                    get_debug_type($child),
                ));
            }
        }

        $this->children = array_values($schema);

        return $this;
    }

    /**
     * Lets the reader collapse this container's content away, mirroring v5's
     * `Layout\Component::collapsible()`. A table supports exactly ONE
     * collapsible container, which is v5's own limit (`pushColumns()` assigns
     * to a single `$collapsibleColumnsLayout` slot); Oriel refuses a second at
     * construction where v5 silently overwrites the first.
     */
    public function collapsible(bool|Closure $condition = true): static
    {
        $this->collapsible = $condition;

        return $this;
    }

    /**
     * Starts the container collapsed. Implies collapsible(), as v5's does: a
     * container that starts collapsed with no way to open it is a container
     * whose content is simply absent.
     */
    public function collapsed(bool|Closure $condition = true): static
    {
        $this->collapsed = $condition;
        $this->collapsible = true;

        return $this;
    }

    /**
     * Whether this container fills the free space beside its siblings inside a
     * Split. Growing is the default, matching Filament's
     * `canGrow(bool $default = true)`, so only grow(false) reaches the wire per
     * canonical form.
     *
     * Outside a Split the flag is inert and the renderer emits no growth class
     * for it, the same documented inertness ADR-0028 L2 gives columnSpan()
     * inside a Flex.
     */
    public function grow(bool|Closure $condition = true): static
    {
        $this->grow = $condition;

        return $this;
    }

    public function isCollapsible(): bool
    {
        return (bool) $this->evaluate($this->collapsible);
    }

    /** @return list<Column|Component> */
    public function children(): array
    {
        return $this->children;
    }

    /**
     * The flattened columns beneath this container, in document order, matching
     * v5's `Component::getColumns()` recursion. This is what "children are the
     * unit" (L2) resolves to everywhere a table needs a real column.
     *
     * @return list<Column>
     */
    public function flatColumns(): array
    {
        $columns = [];

        foreach ($this->children as $child) {
            if ($child instanceof Column) {
                $columns[] = $child;

                continue;
            }

            foreach ($child->flatColumns() as $nested) {
                $columns[] = $nested;
            }
        }

        return $columns;
    }

    /** Every container in this subtree, including this one, in document order. */
    /** @return list<Component> */
    public function flatContainers(): array
    {
        $containers = [$this];

        foreach ($this->children as $child) {
            if ($child instanceof self) {
                foreach ($child->flatContainers() as $nested) {
                    $containers[] = $nested;
                }
            }
        }

        return $containers;
    }

    /**
     * The container's wire object in canonical form. Children are always
     * present (an empty container is refused at construction), every other key
     * is omitted at its default per ADR-0002 minimisation, and a subclass
     * appends its own config through containerProps().
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $container = ['type' => $this->type()] + $this->containerProps();

        if ($this->isCollapsible()) {
            $container['collapsible'] = true;

            if ((bool) $this->evaluate($this->collapsed)) {
                $container['collapsed'] = true;
            }
        }

        // Growing is the default, so only the opt-out is worth a wire key.
        if (! (bool) $this->evaluate($this->grow)) {
            $container['grow'] = false;
        }

        // ADR-0082: a child the author's own condition hid is not in this
        // request's tree. Filtered here as well as at the table's top level,
        // because a container is where a hidden column would otherwise survive
        // the table's own filter.
        $container['children'] = array_values(array_map(
            static fn (Column|Component $child): array => $child->toArray(),
            array_filter(
                $this->children,
                static fn (Column|Component $child): bool => ! $child instanceof Column || ! $child->isHidden(),
            ),
        ));

        return $container;
    }

    /**
     * A subclass's own static config, merged between the type discriminator and
     * the shared chrome so the wire object reads in a stable order.
     *
     * @return array<string, mixed>
     */
    protected function containerProps(): array
    {
        return [];
    }
}
