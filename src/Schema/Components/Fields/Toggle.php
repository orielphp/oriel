<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Concerns\HasToggleAppearance;

/**
 * A boolean toggle field (ADR-0006). Wire-identical to the checkbox, sharing
 * its boolean default through BooleanField: it holds a boolean and emits an on
 * default only. It differs from the checkbox only in the rendered control (a
 * switch) and the affordance it implies, not in the data.
 */
final class Toggle extends BooleanField
{
    use HasToggleAppearance;

    protected function type(): string
    {
        return 'toggle';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        return parent::resolveProps() + $this->toggleAppearanceProps();
    }
}
