<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

/**
 * The chrome of a table's column-manager trigger (ADR-0082): a LABEL and an
 * ICON, and nothing else.
 *
 * THE SAME SHAPE AS `ReorderTrigger`, AND THE SAME REASON, with one correction
 * to how the gap map framed it. That map called this member "the same
 * renderer-chrome-not-an-Action shape as `reorderRecordsTriggerAction()`", and
 * that is true of the SUBSET Oriel can carry rather than of v5's own member:
 * v5 hands the author a full `Action` built at
 * `Table/Concerns/HasColumnManager.php:248-279` (v5.8.2), carrying an icon, a
 * colour, two `extraModalFooterActions()` and an `authorize()`. Oriel's `Action`
 * has no icon surface at all (`Action::hiddenLabel()` refuses on exactly that
 * ground at `Components/Action.php:294`), so the full carrier is unavailable
 * here whatever one thinks of it.
 *
 * So what ports is the ADR-0041 footer-customiser PATTERN, as `ReorderTrigger`
 * ports it: the author is handed the resolved defaults, reads or replaces the
 * two things the control can honour, and anything else is refused structurally
 * because there is nothing else to pass. The day `Action` grows an icon surface
 * this is worth revisiting against v5's fuller member; the decision is recorded
 * rather than assumed closed.
 */
final class ColumnManagerTrigger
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
     * The trigger's accessible name and tooltip. A node-owned translatable
     * default (ADR-0014): setting it replaces the localized string rather than
     * sitting beside it, so a custom label rides the table's `translations`
     * block and needs no key of its own.
     */
    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The trigger's glyph, named from the curated registry the renderer
     * resolves (ADR-0024 D3). Unlike the label there is no existing wire home,
     * so it rides the column-manager block and is emitted only when set.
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
