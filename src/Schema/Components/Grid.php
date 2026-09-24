<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\EntanglesStateWithSingularRelationship;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;
use Oriel\Oriel\Schema\Contracts\DefersLoading;

/**
 * An explicit responsive column grid (ADR-0028), mirroring the verified
 * Filament v5 Grid::make(array|int $columns = 2) construction sugar.
 */
final class Grid extends Component implements CanEntangleWithSingularRelationships, DefersLoading
{
    use CanDeferLoading;
    use EntanglesStateWithSingularRelationship;
    use HasColumns;

    /**
     * @param  int|array<string, int|null>  $columns
     */
    public static function make(int|array $columns = 2): static
    {
        $grid = self::instantiate();
        $grid->columns($columns);
        $grid->configure();

        return $grid;
    }

    protected function columnsWireDefault(): int
    {
        return 2;
    }

    protected function type(): string
    {
        return 'grid';
    }
}
