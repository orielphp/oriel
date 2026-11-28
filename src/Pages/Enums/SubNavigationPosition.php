<?php

declare(strict_types=1);

namespace Oriel\Oriel\Pages\Enums;

/** Where a record page draws its sibling pages, v5's `Filament\Pages\Enums\SubNavigationPosition`. */
enum SubNavigationPosition: string
{
    case Start = 'start';

    case End = 'end';

    case Top = 'top';
}
