<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Slider\Enums;

/**
 * Where a slider draws its labelled pips, v5's
 * `Filament\Forms\Components\Slider\Enums\PipsMode` case for case (ADR-0105).
 * The values are noUiSlider's own `pips.mode` names.
 */
enum PipsMode: string
{
    case Range = 'range';
    case Steps = 'steps';
    case Positions = 'positions';
    case Count = 'count';
    case Values = 'values';
}
