<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Oriel\Oriel\Schema\Component;

/**
 * The eight extra-content positions a labelled component offers around its
 * label and its content, ported from Filament v5's `Entry` and `Field`
 * (`infolists/src/Components/Entry.php:40-54` and
 * `forms/src/Components/Field.php:47-65` at v5.8.1, whose lists agree on these
 * eight and differ only in the two error-message positions a Field adds).
 *
 * THE POSITIONS ARE NAMED SLOTS, not new machinery. ADR-0002 already gives a
 * component a named region carrying a node list, minimised away when empty, and
 * that is exactly the shape v5 uses too: its own setters are `childComponents()`
 * calls under a position key. So this trait is a vocabulary over a mechanism
 * that shipped in v1 rather than a mechanism of its own.
 *
 * WHY A TRAIT RATHER THAN TEN METHODS ON EACH BASE (ADR-0016). A Field and an
 * Entry are different hierarchies that share this surface exactly, and v5
 * duplicates it across three classes (`Field`, `Entry`, `FusedGroup`). Oriel
 * does not, for the reason the display concerns record: a duplicated surface
 * means every later fix either lands three times or lands once and diverges.
 *
 * The slot names are the method names in kebab-case, which is what the protocol
 * schema constrains a slot name to (`Component::SLOT_NAME_PATTERN`).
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
     * The position the only measured consumer demand occupies: the consumer renders a
     * help icon as a sibling immediately after its `<field-label>` in all 21 of
     * its labelled field templates. `hintIcon()` is the preset over this slot.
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
