<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Oriel\Oriel\Schema\Component;

final class Badge extends Component
{
    /**
     * The label is shorthand for a text node in the default slot; there is no content prop on the
     * wire.
     */
    #[\Override]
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
     * A Filament color name from the shared vocabulary; "primary" is the default and is omitted.
     */
    public function color(string|Closure $color): static
    {
        return $this->propUnlessResolved('color', $color, 'primary');
    }

    #[\Override]
    protected function type(): string
    {
        return 'badge';
    }
}
