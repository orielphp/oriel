<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Layout;

use Oriel\Oriel\Schema\Columns\Column;

/**
 * A bordered, padded box around its children (ADR-0034 L1), mirroring the
 * verified Filament v5 `Columns\Layout\Panel::make($schema)`.
 *
 * Panel carries no configuration of its own in v5 and none here: it is one CSS
 * class and nothing else, which is precisely why it earns its place. It is the
 * container an author reaches for to separate a row's secondary content from
 * its primary content, and it pairs with collapsible() from the base for the
 * disclosure v5's own docs demonstrate. The collapse mechanism is NOT
 * Panel-specific in v5 and is not here either; Panel only supplies the box the
 * disclosed content sits in.
 */
final class Panel extends Component
{
    /**
     * @param  array<Column|Component>  $schema
     */
    public static function make(array $schema): self
    {
        $panel = new self;
        $panel->schema($schema);
        $panel->configure();

        return $panel;
    }

    protected function type(): string
    {
        return 'panel';
    }
}
