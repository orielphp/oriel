<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Oriel\Oriel\Schema\Component;

/**
 * The eight extra-content positions a labelled component offers around its label and content, from
 * v5's `Entry` and `Field`, whose lists agree on these eight.
 *
 * The positions are named slots, not new machinery: a named region carrying a node list, minimised
 * away when empty, which is the shape v5 uses too (its setters are `childComponents()` calls under
 * a position key).
 *
 * A trait rather than methods on each base: a Field and an Entry are different hierarchies sharing
 * this surface exactly, and v5 duplicates it across `Field`, `Entry` and `FusedGroup`. The slot
 * names are the method names in kebab-case, as the protocol constrains a slot name
 * (`Component::SLOT_NAME_PATTERN`).
 */
trait HasExtraContent
{
    /** @param  array<Component>  $components */
    public function aboveLabel(array $components): static
    {
        return $this->slot('above-label', $components);
    }

    /** @param  array<Component>  $components */
    public function belowLabel(array $components): static
    {
        return $this->slot('below-label', $components);
    }

    /** @param  array<Component>  $components */
    public function beforeLabel(array $components): static
    {
        return $this->slot('before-label', $components);
    }

    /**
     * The position where a help icon conventionally sits, immediately after the label.
     * `hintIcon()` is the preset over this slot.
     *
     * @param  array<Component>  $components
     */
    public function afterLabel(array $components): static
    {
        return $this->slot('after-label', $components);
    }

    /** @param  array<Component>  $components */
    public function aboveContent(array $components): static
    {
        return $this->slot('above-content', $components);
    }

    /** @param  array<Component>  $components */
    public function belowContent(array $components): static
    {
        return $this->slot('below-content', $components);
    }

    /** @param  array<Component>  $components */
    public function beforeContent(array $components): static
    {
        return $this->slot('before-content', $components);
    }

    /** @param  array<Component>  $components */
    public function afterContent(array $components): static
    {
        return $this->slot('after-content', $components);
    }
}
