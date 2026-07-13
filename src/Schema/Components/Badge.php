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
        $badge = parent::make();

        return $label === null ? $badge : $badge->schema([Text::make($label)]);
    }

    public function tone(string $tone): static
    {
        return $this->prop('tone', $tone);
    }

    protected function type(): string
    {
        return 'badge';
    }
}
