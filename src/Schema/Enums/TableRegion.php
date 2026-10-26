<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The five places inside a table that draw the host's nodes, each the slot name it travels under.
 * A filter's placement() names one too.
 */
enum TableRegion: string
{
    case ToolbarStart = 'toolbar-start';
    case ToolbarEnd = 'toolbar-end';
    case AboveContent = 'above-content';
    case BelowContent = 'below-content';
    case Footer = 'footer';
}
