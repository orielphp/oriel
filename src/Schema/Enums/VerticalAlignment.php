<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where a cell's content sits on the cross axis, v5's `Filament\Support\Enums\VerticalAlignment`
 * member set, each case backed by the exact wire string, so `VerticalAlignment::End` and a bare
 * `'end'` normalise to the same value.
 */
enum VerticalAlignment: string
{
    case Start = 'start';
    case Center = 'center';
    case End = 'end';
}
