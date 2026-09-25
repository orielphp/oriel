<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Layout;

use Oriel\Oriel\Schema\Columns\Column;

/**
 * A bordered, padded box around its children, v5's `Columns\Layout\Panel::make($schema)`. It
 * carries no configuration in v5 or here. It separates a row's secondary content from its primary
 * content, and pairs with collapsible() from the base for the disclosure v5's docs show.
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
