<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * The container grid concern (ADR-0028), shared by Grid, Section, and
 * Fieldset. A bare integer carries Filament's semantics (that many columns
 * from lg upward, one below); a breakpoint-keyed array maps the ADR-0028
 * bounded vocabulary. The canonical value is omitted when it equals the
 * container type's own wire default, which the renderer applies from its
 * side, so an omitted prop and an explicit default render identically.
 */
trait HasColumns
{
    /**
     * @param  int|array<string, int|null>  $columns
     */
    public function columns(int|array $columns = 2): static
    {
        return $this->propUnless('columns', GridVocabulary::normalizeColumns($columns), $this->columnsWireDefault());
    }

    /**
     * The column count an omitted columns prop means for this container type:
     * 2 for grid and fieldset (the verified Filament defaults), 1 for section.
     */
    abstract protected function columnsWireDefault(): int;
}
