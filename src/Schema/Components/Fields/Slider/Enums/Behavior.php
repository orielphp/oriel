<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Slider\Enums;

/**
 * How a slider's track and handles respond to the pointer, v5's
 * `Filament\Forms\Components\Slider\Enums\Behavior` case for case (ADR-0105).
 * The values are noUiSlider's own `behaviour` keywords.
 */
enum Behavior: string
{
    case Tap = 'tap';
    case Drag = 'drag';
    case Fixed = 'fixed';
    case Unconstrained = 'unconstrained';
    case SmoothSteps = 'smooth-steps';
}
