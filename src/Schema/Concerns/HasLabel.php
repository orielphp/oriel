<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * The visible label prop, shared by the builders that carry one: a form field,
 * an action, and an action group. Set through the shared prop() helper, which
 * resolves a Closure at serialization (ADR-0017 D2).
 */
trait HasLabel
{
    public function label(string|Closure $label): static
    {
        return $this->prop('label', $label);
    }

    /**
     * Hides the label VISUALLY, keeping it on the wire as the accessible name.
     * v5-exact in both name and semantics (re-verified against current v5
     * source, not inherited from the entry-side note this ports): shipped
     * 2026-07-26 on this shared concern rather than duplicated per family, so
     * a form field inherits it exactly like the label it sits beside. Omitted
     * from the wire until set, per ADR-0002 canonical form, through the same
     * propUnlessResolved() idiom every other boolean indicator uses (see
     * Field::disabled()).
     *
     * A table COLUMN deliberately does not get this: a headerless table is
     * columns-layout mode's answer to a redundant heading (ADR-0034 L1/L2),
     * not a per-column label flag, so HasDisplayLabel (the column/entry
     * label surface) stays without it.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('hiddenLabel', $condition, false);
    }
}
