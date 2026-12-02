<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

/**
 * The label and icon of a piece of table chrome, nothing else: the renderer draws these controls
 * itself and reads only those two, so an author handed v5's whole Action would hold inert setters.
 * The author receives the resolved defaults and reads or replaces the two things the control
 * honours. One carrier per control keeps the closure's type name its own.
 */
abstract class TriggerChrome
{
    final protected function __construct(
        private string $label,
        private string $icon,
    ) {}

    /** Seeded with the resolved defaults, so setting one keeps the other. */
    final public static function make(string $label, string $icon): static
    {
        return new static($label, $icon);
    }

    /** The accessible name, or the visible text where the control draws one. Setting it replaces the localized default, so a custom label rides the table's `translations` block and needs no key of its own. */
    final public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /** The glyph, named from the curated registry. It rides the control's block and is emitted only when set. */
    final public function icon(string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    final public function resolvedLabel(): string
    {
        return $this->label;
    }

    final public function resolvedIcon(): string
    {
        return $this->icon;
    }
}
