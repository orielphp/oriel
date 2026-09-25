<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

/** Wire-identical to Toggle; only a pre-checked default is emitted. */
final class Checkbox extends BooleanField
{
    protected function type(): string
    {
        return 'checkbox';
    }
}
