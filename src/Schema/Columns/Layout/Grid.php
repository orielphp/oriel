<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Layout;

use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * A responsive grid of children (ADR-0034 L1), mirroring the verified Filament
 * v5 `Columns\Layout\Grid::make($columns)->schema($schema)`.
 *
 * v5's construction sugar takes the track count first and the children through
 * schema(), unlike its Split/Stack/Panel siblings, and Oriel keeps that
 * asymmetry rather than smoothing it: rule 1 is to follow Filament naming and
 * shape where an equivalent exists, and an author who knows one knows the other.
 *
 * The track counts ride the ADR-0028 bounded vocabulary and normalise through
 * exactly the same GridVocabulary::normalizeColumns() the schema-layout Grid
 * node uses, so a breakpoint map means the same thing and minimises the same
 * way in both places.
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
     * The track count is always present. Unlike the schema-layout Grid node,
     * which omits its own default of 2, a table layout Grid has no ambient
     * grid to fall back to: its tracks are the whole reason the container
     * exists, so the wire states them.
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
