<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Layout;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\Concerns\CanBeHiddenResponsively;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Concerns\HasExtraAttributes;

/**
 * The shared base for a table layout container.
 *
 * A container is neither a Column nor a schema Component, as v5 puts its layout component under
 * `ViewComponent`: it has no single attribute, so sortable(), searchable(), toggleable() and a
 * row anchor mean nothing, and those methods do not exist here, so the combination cannot be
 * written.
 *
 * Children are the unit. Every table lookup (sort and search whitelists, the row-shape boundary,
 * anchor eligibility) reads the flattened child list columns() produces, as v5's
 * `Component::getColumns()` recurses. Nesting is unbounded, as in v5.
 *
 * Declaring any container puts the table into columns-layout mode, a second rendering mode rather
 * than an additive shape: no header row, no column manager, no reordering, as in v5.
 */
abstract class Component
{
    use CanBeHiddenResponsively;
    use Configurable;
    use EvaluatesClosures;
    use HasExtraAttributes;

    /** @var list<Column|Component> */
    protected array $children = [];

    protected bool|Closure $collapsible = false;

    protected bool|Closure $collapsed = false;

    protected bool|Closure $grow = true;

    /**
     * The wire `type` discriminator, shared with cells. The renderer tells a container from a cell
     * by `children`, so an unknown container type can be warned about and skipped rather than
     * mistaken for a column.
     */
    abstract protected function type(): string;

    /**
     * Wide where every caller's type is narrow: this is where the child contract is enforced, so a
     * narrow type would make the check provably dead (PHPStan says so) and leave a runtime hole
     * for an untyped array, such as one from config or JSON. Each subclass's make() keeps the
     * narrow signature.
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
     * On this container's own element, where v5 binds its base bag. Raw like the others.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('root', $attributes, $merge);
    }

    /**
     * Lets the reader collapse this container's content. A table supports one collapsible
     * container, matching v5's single `$collapsibleColumnsLayout` slot; a second is refused where
     * v5 silently overwrites the first.
     */
    public function collapsible(bool|Closure $condition = true): static
    {
        $this->collapsible = $condition;

        return $this;
    }

    /**
     * Starts the container collapsed, implying collapsible(), as in v5: collapsed with no way to
     * open is simply absent.
     */
    public function collapsed(bool|Closure $condition = true): static
    {
        $this->collapsed = $condition;
        $this->collapsible = true;

        return $this;
    }

    /**
     * Whether this container fills the free space beside its siblings inside a Split. Growing is
     * the default, as in v5, so only grow(false) reaches the wire. Inert outside a Split.
     */
    public function grow(bool|Closure $condition = true): static
    {
        $this->grow = $condition;

        return $this;
    }

    /** @return array<string, mixed> */
    protected function evaluationBag(): array
    {
        return ['layout' => $this];
    }

    public function isCollapsible(): bool
    {
        return (bool) $this->evaluate($this->collapsible);
    }

    /**
     * The flattened columns beneath this container, in document order, as v5's
     * `Component::getColumns()` recurses. This is what a table reads wherever it needs a real
     * column.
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

    /**
     * Every container in this subtree, this one included, in document order.
     *
     * @return list<Component>
     */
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
     * The container's wire object in canonical form: children always present (an empty container
     * is refused at construction), every other key omitted at its default, and a subclass's config
     * appended through containerProps().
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

        $container += $this->responsiveProps();

        $this->refuseRecordReadingBag('root', 'layout column');

        $attributes = $this->resolvedExtraAttributes('root');

        if ($attributes !== []) {
            $container['extraAttributes'] = (object) $attributes;
        }

        // A child the author's condition hid is not in this request's tree. Filtered here as well
        // as at the table's top level, because a container is where a hidden column would
        // otherwise survive.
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
