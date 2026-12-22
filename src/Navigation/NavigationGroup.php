<?php

declare(strict_types=1);

namespace Oriel\Oriel\Navigation;

use Closure;
use Illuminate\Container\Container;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\AttributeNames;
use Oriel\Oriel\Support\Registrations;

/**
 * A declared sidebar group, v5's `NavigationGroup` (ADR-0181). Declaring one sets its icon and
 * collapse behaviour and fixes its place: declared groups come first in the order declared, then
 * the groups only items name. Items still join a group by its label.
 */
final class NavigationGroup
{
    private string|Closure|null $icon = null;

    private bool|Closure $collapsed = false;

    private bool|Closure|null $collapsible = null;

    /** @var list<NavigationItem> */
    private array $items = [];

    /** @var list<array<string, mixed>|Closure> */
    private array $extraSidebarAttributes = [];

    /** @var list<array<string, mixed>|Closure> */
    private array $extraTopbarAttributes = [];

    private function __construct(private string|Closure $label) {}

    public static function make(string|Closure $label): self
    {
        return new self($label);
    }

    public function label(string|Closure $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function icon(string|Closure|null $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    /** Starts the group closed for a reader who never toggled it. Implies collapsible, as in v5. */
    public function collapsed(bool|Closure $condition = true): self
    {
        $this->collapsed = $condition;
        $this->collapsible = $condition;

        return $this;
    }

    /** Null follows `Oriel::collapsibleNavigationGroups()`, true by default. */
    public function collapsible(bool|Closure|null $condition = true): self
    {
        $this->collapsible = $condition;

        return $this;
    }

    /**
     * v5's `extraSidebarAttributes()`: attributes on the group's element in the sidebar, raw as
     * `extraAttributes()` is. `merge: true` adds a layer whose keys win over those before it.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraSidebarAttributes(array|Closure $attributes, bool $merge = false): self
    {
        $this->extraSidebarAttributes = self::layer($this->extraSidebarAttributes, $attributes, $merge);

        return $this;
    }

    /**
     * v5's `extraTopbarAttributes()`: attributes on the group's menu in the top navigation, which
     * the sidebar never draws.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraTopbarAttributes(array|Closure $attributes, bool $merge = false): self
    {
        $this->extraTopbarAttributes = self::layer($this->extraTopbarAttributes, $attributes, $merge);

        return $this;
    }

    /**
     * The items a sub navigation draws under this group (v5's `NavigationGroup::items()`). The
     * sidebar ignores them: its items name a group with `NavigationItem::group()`.
     *
     * @param  list<NavigationItem>  $items
     */
    public function items(array $items): self
    {
        $this->items = $items;

        return $this;
    }

    /**
     * @internal
     *
     * @return list<NavigationItem>
     */
    public function itemList(): array
    {
        return $this->items;
    }

    /** @internal */
    public function getLabel(): string
    {
        return self::text($this->label) ?? '';
    }

    /**
     * @internal
     *
     * @return array{icon?: string, collapsed?: true, collapsible?: false, extraSidebarAttributes?: array<string, mixed>, extraTopbarAttributes?: array<string, mixed>}
     */
    public function attributes(): array
    {
        $attributes = [];

        if (($icon = self::text($this->icon)) !== null) {
            $attributes['icon'] = $icon;
        }

        $collapsible = self::value($this->collapsible);
        $collapsible = $collapsible === null ? Registrations::collapsibleGroups() : (bool) $collapsible;

        if (! $collapsible) {
            $attributes['collapsible'] = false;
        } elseif (self::value($this->collapsed)) {
            $attributes['collapsed'] = true;
        }

        foreach (['extraSidebarAttributes' => $this->extraSidebarAttributes, 'extraTopbarAttributes' => $this->extraTopbarAttributes] as $key => $layers) {
            if (($bag = self::fold($layers)) !== []) {
                $attributes[$key] = $bag;
            }
        }

        return $attributes;
    }

    /**
     * @param  list<array<string, mixed>|Closure>  $layers
     * @param  array<string, mixed>|Closure  $attributes
     * @return list<array<string, mixed>|Closure>
     */
    private static function layer(array $layers, array|Closure $attributes, bool $merge): array
    {
        if (is_array($attributes)) {
            AttributeNames::assert($attributes);
        }

        return $merge ? [...$layers, $attributes] : [$attributes];
    }

    /**
     * @param  list<array<string, mixed>|Closure>  $layers
     * @return array<string, mixed>
     */
    private static function fold(array $layers): array
    {
        $bag = [];

        foreach ($layers as $layer) {
            $resolved = self::value($layer);

            if (! is_array($resolved)) {
                throw new InvalidArgumentException(sprintf('An extra attributes closure must return an array of attributes, and this one returned %s.', get_debug_type($resolved)));
            }

            AttributeNames::assert($resolved);
            $bag = [...$bag, ...$resolved];
        }

        return $bag;
    }

    private static function text(mixed $value): ?string
    {
        $value = self::value($value);

        return is_scalar($value) && filled($value) ? (string) $value : null;
    }

    private static function value(mixed $value): mixed
    {
        return $value instanceof Closure ? Container::getInstance()->call($value) : $value;
    }
}
