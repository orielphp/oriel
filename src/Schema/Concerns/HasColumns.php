<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * The container grid, shared by Grid, Section and Fieldset. A bare integer carries v5's semantics
 * (that many columns from lg upward, one below); a breakpoint-keyed array maps the bounded
 * vocabulary. The value is omitted when it equals the container type's wire default, which the
 * renderer applies, so an omitted prop and an explicit default render identically.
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
     * The column count an omitted columns prop means for this container type: 2 for grid and
     * fieldset (v5's defaults), 1 for section.
     */
    abstract protected function columnsWireDefault(): int;
}
