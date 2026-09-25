<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Concerns\HasToggleAppearance;

/** Wire-identical to Checkbox; only the rendered control (a switch) differs. */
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
