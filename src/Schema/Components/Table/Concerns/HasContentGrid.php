<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * v5's `contentGrid()`: the records of a columns-layout table draw as cards in a responsive grid
 * rather than as a divided list. The shape is v5's array of breakpoint to column count, over
 * Grid's bounded vocabulary (1 to 12 columns, `default` to `2xl`), so a count with no class in the
 * renderer's literal tables is refused where v5 would write a style the stylesheet cannot read.
 */
trait HasContentGrid
{
    /** @var array<string, int|null>|Closure|null */
    private array|Closure|null $contentGrid = null;

    /**
     * @param  array<string, int|null>|Closure|null  $grid
     */
    public function contentGrid(array|Closure|null $grid): static
    {
        if (is_array($grid)) {
            GridVocabulary::normalizeColumns($grid);
        }

        $this->contentGrid = $grid;

        return $this;
    }

    /**
     * The wire shape: a bare count when only `lg` is set, as Grid's `columns` collapse, else the
     * breakpoint map with `default` left out when it is the implicit one column.
     *
     * @return int|non-empty-array<string, int>|null
     */
    public function resolvedContentGrid(): int|array|null
    {
        $grid = $this->evaluate($this->contentGrid);

        if ($grid === null) {
            return null;
        }

        if (! is_array($grid)) {
            throw new InvalidArgumentException(sprintf('contentGrid() resolved to %s, but a grid is an array of breakpoint to column count, such as [\'md\' => 2, \'xl\' => 3].', get_debug_type($grid)));
        }

        return GridVocabulary::normalizeColumns($grid);
    }

    /**
     * v5 draws the grid on the record list of columns-layout mode and nowhere else, and ignores the
     * call on a headed table; refused here, as striped() is in layout mode.
     */
    private function guardContentGrid(): void
    {
        if ($this->resolvedContentGrid() !== null && ! $this->hasColumnsLayout()) {
            throw new InvalidArgumentException(
                'This table calls contentGrid() but declares no layout columns: the grid arranges the records of columns-layout mode, a headed table has no record list to arrange. Filament accepts the call here and changes nothing. Declare a layout column, or drop the grid.',
            );
        }
    }
}
