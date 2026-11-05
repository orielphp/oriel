<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;

final class Checkbox extends BooleanField
{
    use HasExtraInputAttributes;

    #[\Override]
    protected function type(): string
    {
        return 'checkbox';
    }
}
