<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;

final class Stack extends Component
{
    use CanBeDisabled;

    public function gap(int $gap): static
    {
        return $this->prop('gap', $gap);
    }

    #[\Override]
    protected function type(): string
    {
        return 'stack';
    }
}
