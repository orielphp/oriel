<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use InvalidArgumentException;

/**
 * A column that renders a colour value as a swatch (ADR-0034 C1).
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
 * column is defined: v5's ringless swatch renders white invisibly on a light
 * table and near-black invisibly in dark, so the renderer draws a border ring
 * unconditionally.
 */
final class ColorColumn extends Column
{
    protected bool|Closure $copyable = false;

    protected string|Closure|null $copyMessage = null;

    protected string|Closure|null $alt = null;

    public string $type {
        get => 'color';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /**
     * The swatch's accessible name. A static string names every swatch in the
     * column identically, which is rarely useful; a Closure is per record and
     * receives the standard `state`, `record`, `column` set. Unset, the name is
     * the colour value.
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

    /**
     * A cell does one thing when clicked (ADR-0033 L2), and a copyable swatch is
     * that one thing. Rejected in either declaration order, because the base
     * setters call this hook too, so copyable()->url() and url()->copyable() both
     * fail rather than one of them silently winning.
     *
     * This guard is now load bearing for the L1 no-nested-anchor guarantee: the
     * predicate keeps a copyable swatch off the row anchor, the single wrapper
     * site in OrielTable keeps the cell's own wrappers exclusive, and this stops
     * a copy button being nested inside a cell link.
     */
    protected function guardExclusiveCellBehaviour(): void
    {
        parent::guardExclusiveCellBehaviour();

        if ((bool) $this->evaluate($this->copyable) && ($this->hasCellUrl() || $this->hasCellAction())) {
            throw new InvalidArgumentException(sprintf(
                'The column "%s" is copyable and also sets url() or action(); a copyable swatch is already the cell\'s click target.',
                $this->key,
            ));
        }
    }

    /** The confirmation announced after a successful copy. */
    public function copyMessage(string|Closure|null $message): static
    {
        $this->copyMessage = $message;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $column = parent::toArray();

        if ((bool) $this->evaluate($this->copyable)) {
            $column['copyable'] = true;

            $message = $this->copyMessage instanceof Closure
                ? $this->stringOrNull($this->evaluate($this->copyMessage))
                : $this->copyMessage;

            if ($message !== null) {
                $column['copyMessage'] = $message;
            }
        }

        return $column;
    }

    /**
     * A copyable swatch is INTERACTIVE, so it cannot carry the table's row anchor
     * (ADR-0033 L1). The rule there is one thing only: nothing interactive may
     * sit inside the row's <a>. A plain swatch is as inert as an image and stays
     * eligible; a copyable one is a click target, and nesting it inside a
     * navigating anchor makes both unusable, so copyable() removes eligibility
     * exactly as url() and action() do.
     */
    public function isRecordLinkEligible(): bool
    {
        return parent::isRecordLinkEligible() && ! (bool) $this->evaluate($this->copyable);
    }

    /**
     * The colour cell: `{ value, label }`, plus whatever per-record decoration
     * the base contributes (a Closure tooltip, a Closure url). Always structured,
     * because a bare colour string could not carry its own accessible name.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        $colour = $this->stringOrNull($this->format($value, $record)) ?? '';

        // Always present and never empty: an unnamed swatch is exactly the
        // accessibility defect this column exists to avoid. A static alt names
        // every row identically, a Closure names each row from its own record,
        // and either resolving to nothing falls back to the colour value.
        $label = match (true) {
            $this->alt instanceof Closure => $this->stringOrNull($this->evaluateForRecord($this->alt, $value, $record)) ?? $colour,
            is_string($this->alt) => $this->alt,
            default => $colour,
        };

        return ['value' => $colour, 'label' => $label] + $this->cellDecoration($value, $record);
    }
}
