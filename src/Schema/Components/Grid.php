<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\EntanglesStateWithSingularRelationship;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;
use Oriel\Oriel\Schema\Contracts\DefersLoading;

final class Grid extends Component implements CanEntangleWithSingularRelationships, DefersLoading
{
    use CanBeDisabled;
    use CanDeferLoading;
    use CanReceiveExtraAttributes;
    use EntanglesStateWithSingularRelationship;
    use HasColumns;
    use HasInlineLabel;

    /**
     * @param  int|array<string, int|null>  $columns
     */
    #[\Override]
    public static function make(int|array $columns = 2): static
    {
        $grid = self::instantiate();
        $grid->columns($columns);
        $grid->configure();

        return $grid;
    }

    #[\Override]
    protected function columnsWireDefault(): int
    {
        return 2;
    }

    #[\Override]
    protected function type(): string
    {
        return 'grid';
    }
}
