<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Slider\Enums;

/** The values are noUiSlider's `behaviour` keywords. */
enum Behavior: string
{
    case Tap = 'tap';
    case Drag = 'drag';
    case Fixed = 'fixed';
    case Unconstrained = 'unconstrained';
    case SmoothSteps = 'smooth-steps';
}
