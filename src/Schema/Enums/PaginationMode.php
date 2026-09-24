<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * How a table pages its query (ADR-0100 D4), mirroring Filament v5's
 * `Filament\Tables\Enums\PaginationMode`. `Default` is the numbered pager over
 * a counted total; `Simple` and `Cursor` skip the count and page by Previous and
 * Next, by number and by an opaque token on the page key respectively.
 */
enum PaginationMode: string
{
    case Default = 'default';
    case Simple = 'simple';
    case Cursor = 'cursor';
}
