<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;

/** Wire-identical to Toggle; only a pre-checked default is emitted. */
final class Checkbox extends BooleanField
{
    use HasExtraInputAttributes;

    protected function type(): string
    {
        return 'checkbox';
    }
}
