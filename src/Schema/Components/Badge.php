<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Component;

final class Badge extends Component
{
    /**
     * The label is shorthand for a text node in the default slot: there is
     * no content prop on the wire (ADR-0002 forbids bare strings in
     * children, so a badge label is always a child text node).
     */
    public static function make(?string $label = null): static
    {
        $badge = self::instantiate();

        if ($label !== null) {
            $badge->schema([Text::make($label)]);
        }

        $badge->configure();

        return $badge;
    }

    /**
     * A Filament color name from the shared vocabulary (ADR-0008). "primary"
     * is the default and renders the default badge variant, so it is omitted,
     * the same canonical rule Action uses.
     */
    public function color(string $color): static
    {
        return $color === 'primary' ? $this : $this->prop('color', $color);
    }

    protected function type(): string
    {
        return 'badge';
    }
}
