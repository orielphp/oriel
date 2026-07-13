<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Component;

final class Card extends Component
{
    /**
     * @param  array<Component>  $components
     */
    public function header(array $components): static
    {
        return $this->slot('header', $components);
    }

    protected function type(): string
    {
        return 'card';
    }
}
