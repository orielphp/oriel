<?php

declare(strict_types=1);

namespace Oriel\Oriel\Actions;

/** v5's `Filament\Actions\Enums\ActionStatus`: which notification and redirect follow a call. */
enum ActionStatus
{
    case Success;

    case Failure;
}
