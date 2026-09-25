<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

/**
 * The chrome of a table's filters trigger: a label and an icon, nothing else, as `ReorderTrigger`
 * and `ColumnManagerTrigger` are. v5 hands the author a full `Action` (an icon, a colour, footer
 * actions, `authorize()`), and Oriel's `Action` has no icon surface, so what ports is the
 * footer-customiser pattern: the author is handed the resolved defaults and reads or replaces the
 * two things the control honours.
 */
final class FiltersTrigger
{
    private function __construct(
        private string $label,
        private string $icon,
    ) {}

    /** Seeded with the resolved defaults, so setting one keeps the other. */
    public static function make(string $label, string $icon): self
    {
        return new self($label, $icon);
    }

    /**
     * The trigger's accessible name. Setting it replaces the localized default, so a custom label
     * rides the table's `translations` block and needs no key of its own.
     */
    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The trigger's glyph, named from the curated registry. It rides the filter layout block and
     * is emitted only when set.
     */
    public function icon(string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    public function resolvedLabel(): string
    {
        return $this->label;
    }

    public function resolvedIcon(): string
    {
        return $this->icon;
    }
}
