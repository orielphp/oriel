<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;

/**
 * Rendering a value as a colour swatch (ADR-0034 C1, extracted by ADR-0036 E1),
 * shared by ColorColumn and ColorEntry.
 *
 * The cell is always structured (ADR-0024 D2): `{ value, label }`, where value is
 * the raw colour the renderer paints and label is the swatch's accessible name.
 *
 * Two deliberate divergences from Filament v5, both corrections rather than
 * embellishments, recorded in ADR-0034 C1.
 *
 * First, the name. v5's swatch is a bare coloured div with no aria-label, no
 * title, and no visually hidden text, so it has no accessible name at all and
 * cannot pass the axe gate. Oriel always emits one, defaulting to the colour
 * value itself, which is the only self-describing thing a swatch has, and
 * overridable per record through alt(). That method name follows ImageColumn,
 * where required alternative text is also an Oriel addition; the WIRE key is
 * `label`, following IconColumn, whose cell carries its screen-reader text under
 * that name. Both precedents are deliberate: the author reaches for the same
 * word they use on an image, and the renderer reads the same key it already
 * reads for an icon rather than special-casing a second name for one job.
 *
 * Second, the ring, which belongs to the renderer but is worth stating where the
 * swatch is defined: v5's ringless swatch renders white invisibly on a light
 * table and near-black invisibly in dark, so the renderer draws a border ring
 * unconditionally.
 *
 * copyable()/copyMessage() are display concerns too (a Column and an Entry can
 * each be the click target that copies a colour to the clipboard). The rule
 * that a copyable element is interactive, and so may neither carry url()/action()
 * nor sit inside a row anchor, is NOT owned here: it lives once in
 * HasDisplayInteraction, and this trait opts in by answering isCopyableDisplay().
 */
trait HasColorSwatchDisplay
{
    protected bool|Closure $copyable = false;

    protected string|Closure|null $copyMessage = null;

    protected string|Closure|null $alt = null;

    /**
     * The swatch's accessible name. A static string names every swatch in the
     * column identically, which is rarely useful; a Closure is per record and
     * receives the standard `state`, `record`, `column`/`entry` set. Unset, the
     * name is the colour value.
     */
    public function alt(string|Closure|null $alt): static
    {
        $this->alt = $alt;

        return $this;
    }

    /**
     * Copies the colour value to the clipboard on click (ADR-0034 C1b), matching
     * Filament v5's copyable().
     *
     * The rule-6 hazard rides with it and is recorded rather than discovered:
     * navigator.clipboard requires a secure context, so on plain http the copy
     * cannot succeed, and neither Pest layer can see that. The renderer reports
     * the failure rather than silently doing nothing, which is the testable part.
     */
    public function copyable(bool|Closure $condition = true): static
    {
        $this->copyable = $condition;

        $this->guardExclusiveCellBehaviour();

        return $this;
    }

    /** The confirmation announced after a successful copy. */
    public function copyMessage(string|Closure|null $message): static
    {
        $this->copyMessage = $message;

        return $this;
    }

    /**
     * The static copy configuration on the wire.
     *
     * @return array<string, mixed>
     */
    protected function colorSwatchDisplayProps(): array
    {
        $props = [];

        if ((bool) $this->evaluate($this->copyable)) {
            $props['copyable'] = true;

            $message = $this->copyMessage instanceof Closure
                ? $this->stringOrNull($this->evaluate($this->copyMessage))
                : $this->copyMessage;

            if ($message !== null) {
                $props['copyMessage'] = $message;
            }
        }

        return $props;
    }

    /**
     * The colour cell: `{ value, label }`, plus whatever per-record decoration
     * the base contributes (a Closure tooltip, a Closure url). Always structured,
     * because a bare colour string could not carry its own accessible name.
     */
    protected function serializeColorSwatchCell(mixed $value, mixed $record = null): mixed
    {
        $colour = $this->stringOrNull($this->format($value, $record)) ?? '';

        // Always present and never empty: an unnamed swatch is exactly the
        // accessibility defect this trait exists to avoid. A static alt names
        // every row identically, a Closure names each row from its own record,
        // and either resolving to nothing falls back to the colour value.
        $label = match (true) {
            $this->alt instanceof Closure => $this->stringOrNull($this->evaluateForRecord($this->alt, $value, $record)) ?? $colour,
            is_string($this->alt) => $this->alt,
            default => $colour,
        };

        return ['value' => $colour, 'label' => $label] + $this->cellDecoration($value, $record);
    }

    /**
     * A copyable swatch IS a click target. Answering true here is the ONLY
     * thing this type does to earn both halves of the rule: the construction
     * refusal in HasDisplayInteraction, and the row-anchor exclusion in
     * Column::isRecordLinkEligible.
     */
    protected function isCopyableDisplay(): bool
    {
        return (bool) $this->evaluate($this->copyable);
    }
}
