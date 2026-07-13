<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Component;

final class Badge extends Component
{
    public function tone(string $tone): static
    {
        return $this->prop('tone', $tone);
    }

    protected function type(): string
    {
        return 'badge';
    }
}
