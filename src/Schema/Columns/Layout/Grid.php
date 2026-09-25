<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Layout;

use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * A responsive grid of children, v5's `Columns\Layout\Grid::make($columns)->schema($schema)`. v5
 * takes the track count first and the children through schema(), unlike its Split, Stack and Panel
 * siblings, and Oriel keeps that asymmetry to follow v5's shape. Track counts normalise through
 * the same GridVocabulary::normalizeColumns() the schema-layout Grid uses, so a breakpoint map
 * means the same in both.
 */
final class Grid extends Component
{
    /** @var int|array<string, int> */
    private int|array $columns;

    /**
     * @param  int|array<string, int|null>  $columns
     */
    public static function make(int|array $columns = 2): self
    {
        $grid = new self;
        $grid->columns($columns);
        $grid->configure();

        return $grid;
    }

    /**
     * @param  int|array<string, int|null>  $columns
     */
    public function columns(int|array $columns): self
    {
        $this->columns = GridVocabulary::normalizeColumns($columns);

        return $this;
    }

    /**
     * The track count is always present: unlike the schema-layout Grid, which omits its default of
     * 2, a table layout Grid has no ambient grid to fall back to.
     *
     * @return array<string, mixed>
     */
    protected function containerProps(): array
    {
        return ['columns' => $this->columns];
    }

    protected function type(): string
    {
        return 'grid';
    }
}
