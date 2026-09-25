<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

/**
 * The chrome of a table's reorder-mode toggle: a label and an icon per state, nothing else.
 *
 * Not an `Action`, where v5's `reorderRecordsTriggerAction()` hands the author one to mutate. The
 * toggle is renderer chrome: a real `<Button>` carrying `:aria-pressed`, which v5's icon button
 * lacks, so an action node would lose the pressed state. And Oriel's `Action` has no icon surface
 * (`Action::hiddenLabel()` refuses on that ground).
 *
 * What ports is the footer-customiser pattern: the author is handed the resolved default and reads
 * or replaces the two things the control honours. A reorder trigger has exactly two settable
 * properties, so the refusal of anything else is structural.
 */
final class ReorderTrigger
{
    private function __construct(
        private string $label,
        private string $icon,
    ) {}

    /**
     * Seeded with the resolved defaults, so a closure that sets only the icon keeps the localized
     * label and vice versa.
     */
    public static function make(string $label, string $icon): self
    {
        return new self($label, $icon);
    }

    /**
     * The toggle's visible text in this state. Setting it replaces the localized default, so a
     * custom label rides the table's `translations` block and needs no key of its own.
     */
    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The toggle's icon in this state, named from the curated registry. It rides the reorder block
     * and is emitted only when set.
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
