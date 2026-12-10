<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support;

use Oriel\Oriel\Schema\Enums\TableRegion;

/**
 * The table hooks the server can serve, each named after v5's `TablesRenderHook` constant and each
 * a region of the table node ADR-0150 built.
 */
enum TablesRenderHook: string
{
    case ContentBefore = 'table.content.before';
    case ContentAfter = 'table.content.after';
    case ToolbarStart = 'table.toolbar.start';
    case ToolbarEnd = 'table.toolbar.end';

    public function region(): TableRegion
    {
        return match ($this) {
            self::ContentBefore => TableRegion::AboveContent,
            self::ContentAfter => TableRegion::BelowContent,
            self::ToolbarStart => TableRegion::ToolbarStart,
            self::ToolbarEnd => TableRegion::ToolbarEnd,
        };
    }
}
