<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

final class Textarea extends TextField
{
    public function rows(int $rows): static
    {
        return $this->prop('rows', $rows);
    }

    protected function type(): string
    {
        return 'textarea';
    }
}
