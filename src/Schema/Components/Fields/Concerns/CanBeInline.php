<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/**
 * Whether a boolean field's label sits BESIDE its control or above it
 * (ADR-0060). Filament v5's `CanBeInline`, shared there by `Checkbox` and
 * `Toggle` and shared here by the same two through `BooleanField`.
 *
 * IT IS AN OPT-OUT, NOT AN OPT-IN, and the parity row read it the other way
 * round. v5 declares `protected bool | Closure $isInline = true`
 * (`packages/forms/src/Components/Concerns/CanBeInline.php:9`) and NEITHER
 * Checkbox nor Toggle overrides it, so beside-the-control is already both
 * frameworks' default: Oriel's checkbox adapter has rendered
 * `orientation="horizontal"` since ADR-0006. What was missing is `inline(false)`,
 * which stacks the label above the control for a field whose label is long
 * enough that a single row reads badly.
 *
 * Omitted from the wire at its true default per ADR-0002 canonical form, so an
 * ordinary field carries no flag and only the opt-out crosses — the same
 * serialization shape `native()` and `showSuggestionsWhenEmpty()` use.
 *
 * NOT REPRODUCED: v5's `isInline()` silently returns false whenever
 * `hasInlineLabel()` is true, so an inline LABEL quietly cancels an inline
 * CONTROL. Oriel has no `inlineLabel()`, so there is nothing to cancel and no
 * hidden precedence rule to import.
 */
trait CanBeInline
{
    public function inline(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('inline', $condition, true);
    }
}
