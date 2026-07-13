<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Component;

final class Stack extends Component
{
    public function gap(int $gap): static
    {
        return $this->prop('gap', $gap);
    }

    protected function type(): string
    {
        return 'stack';
    }
}
