<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

/**
 * The chrome of a table's reorder-mode toggle (ADR-0071 D2, built by that
 * record's amendment): a LABEL and an ICON, per state, and nothing else.
 *
 * WHY THIS IS NOT AN `Action`, which is the one place this diverges from v5.
 * v5's `reorderRecordsTriggerAction()` hands the author a real `Action` and
 * mutates it (`Table/Concerns/CanReorderRecords.php:71-92`, v5.7.6). Two facts
 * make that carrier wrong here, and both were measured rather than assumed.
 * ADR-0071 D1's own verdict is that the toggle is RENDERER CHROME rather than an
 * `Action` node: it is a real `<Button>` carrying `:aria-pressed`, which v5's
 * icon button does not (`aria-pressed` appears nowhere in `packages/tables`, nor
 * in the `filament::components.icon-button` view its trigger renders through),
 * so converting it into an action node would lose the pressed state. And Oriel's
 * `Action` has NO icon surface at all — `Action::hiddenLabel()` refuses on
 * exactly that ground and says an icon surface has to land first
 * (`Components/Action.php:222`) — so half of the elected shape could not travel
 * on an `Action` even if the first reason did not apply.
 *
 * The ADR-0041 footer-customiser PATTERN is what is ported, rather than its
 * carrier: the author is handed the resolved default, reads or replaces the two
 * things the control can honour, and anything else is refused. Here the refusal
 * is structural rather than a runtime key diff, because a reorder trigger has
 * exactly two settable properties and no others exist to be passed.
 */
final class ReorderTrigger
{
    private function __construct(
        private string $label,
        private string $icon,
    ) {}

    /**
     * Seeded with the resolved defaults, so a closure that sets only the icon
     * keeps the localized label and vice versa.
     */
    public static function make(string $label, string $icon): self
    {
        return new self($label, $icon);
    }

    /**
     * The toggle's visible text in this state. A node-owned translatable default
     * (ADR-0014): setting it replaces the localized string rather than sitting
     * beside it, which is why a custom label rides the table's `translations`
     * block on the wire and needs no key of its own.
     */
    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The toggle's icon in this state, named from the curated registry the
     * renderer resolves (ADR-0024). Unlike the label there is no existing wire
     * home for it, so it rides the reorder block and is emitted only when an
     * author asked for one.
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
