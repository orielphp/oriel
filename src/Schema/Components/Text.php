<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Component;

final class Text extends Component
{
    public static function make(?string $content = null): static
    {
        $text = parent::make();

        return $content === null ? $text : $text->content($content);
    }

    public function content(string $content): static
    {
        return $this->prop('content', $content);
    }

    protected function type(): string
    {
        return 'text';
    }
}
