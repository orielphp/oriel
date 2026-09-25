<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Repeater;

use Closure;
use Oriel\Oriel\Schema\Concerns\HasTableColumnHeading;
use Oriel\Oriel\Schema\Support\FlexVocabulary;

/**
 * One column heading of Repeater::table(), v5's forms TableColumn. A forms twin rather than the
 * entries class, as v5 keeps them apart; the vocabulary matches the entries column (label,
 * alignment, CSS width, wrapHeader, hiddenHeaderLabel), plus verticalAlignment() here only, as in
 * v5. `markAsRequired()` is not ported: the asterisk comes from the paired field's own `required`.
 * Divergence: alignment applies to the header and its cells together, where v5 aligns the header
 * only.
 */
final class TableColumn
{
    use HasTableColumnHeading;

    private string|Closure|null $verticalAlignment = null;

    /**
     * Bounded through FlexVocabulary, since the renderer maps values through a class table (v5
     * interpolates any string into the class, an injection). "start" is omitted because the cells
     * already paint `align-top`; v5's default is middle, and matching it would restyle every
     * shipped table repeater.
     */
    public function verticalAlignment(string|Closure $alignment): self
    {
        $this->verticalAlignment = $alignment instanceof Closure
            ? $alignment
            : FlexVocabulary::normalizeVerticalAlignment($alignment);

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->headingArray('repeater table column', $this->verticalAlignmentKey());
    }

    /**
     * The one key the infolists twin lacks.
     *
     * @return array<string, mixed>
     */
    private function verticalAlignmentKey(): array
    {
        $verticalAlignment = $this->evaluate($this->verticalAlignment);

        if (! is_string($verticalAlignment) || $verticalAlignment === '') {
            return [];
        }

        // A closure escapes the setter's guard, so it is bounded here; "start" folds onto the
        // default.
        $verticalAlignment = FlexVocabulary::normalizeVerticalAlignment($verticalAlignment);

        return $verticalAlignment === 'start' ? [] : ['verticalAlignment' => $verticalAlignment];
    }
}
