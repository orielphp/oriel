<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Slider\Enums;

/** v5's PipsMode cases; the values are noUiSlider's `pips.mode` names. */
enum PipsMode: string
{
    case Range = 'range';
    case Steps = 'steps';
    case Positions = 'positions';
    case Count = 'count';
    case Values = 'values';
}
