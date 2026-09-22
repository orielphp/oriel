<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

/**
 * The chrome of a table's filters trigger (ADR-0094): a LABEL and an ICON, and
 * nothing else.
 *
 * THE THIRD INSTANCE OF ONE PATTERN, after `ReorderTrigger` (ADR-0071) and
 * `ColumnManagerTrigger` (ADR-0082), and the reason is unchanged across all
 * three: v5 hands the author a full `Action`
 * (`tables/src/Table/Concerns/HasFilters.php:254-283` at v5.8.4, carrying an
 * icon, a colour, two `extraModalFooterActions()` and an `authorize()`), and
 * Oriel's `Action` has no icon surface at all — `Action::hiddenLabel()` refuses
 * on exactly that ground. So the carrier cannot be an Action here whatever one
 * thinks of it, and what ports is the ADR-0041 footer-customiser PATTERN: the
 * author is handed the resolved defaults, reads or replaces the two things the
 * control can honour, and anything else is refused structurally because there
 * is nothing else to pass.
 *
 * The gap map framed this family as riding "the ReorderTrigger + ResolvesChrome
 * precedent", and the second half of that is wrong: `ResolvesChrome` is the
 * package's TRANSLATION-STRING trait (`chrome(string $key)` over `trans()`),
 * used by every node that emits a localized word, and it carries no
 * configuration-object pattern at all. The precedent is the two carrier classes,
 * and by the time this shipped there were two of them rather than the one the
 * cell names.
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
     * The trigger's accessible name. A node-owned translatable default
     * (ADR-0014): setting it replaces the localized string rather than sitting
     * beside it, so a custom label rides the table's `translations` block and
     * needs no key of its own.
     */
    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The trigger's glyph, named from the curated registry the renderer
     * resolves (ADR-0024 D3). Unlike the label there is no existing wire home,
     * so it rides the filter layout block and is emitted only when set.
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
