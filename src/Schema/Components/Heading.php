<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Component;

final class Heading extends Component
{
    public static function make(?string $content = null): static
    {
        $heading = parent::make();

        return $content === null ? $heading : $heading->content($content);
    }

    public function content(string $content): static
    {
        return $this->prop('content', $content);
    }

    public function level(int $level): static
    {
        return $this->prop('level', $level);
    }

    protected function type(): string
    {
        return 'heading';
    }
}
