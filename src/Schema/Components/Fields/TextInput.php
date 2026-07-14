<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

final class TextInput extends TextField
{
    protected function type(): string
    {
        return 'text-input';
    }
}
