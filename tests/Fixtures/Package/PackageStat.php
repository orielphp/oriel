<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\Fixtures\Package;

use Oriel\Oriel\Schema\CustomComponent;

final class PackageStat extends CustomComponent
{
    public function label(string $label): static
    {
        return $this->prop('label', $label);
    }

    protected function nodeType(): string
    {
        return 'acme:stat-card';
    }
}
