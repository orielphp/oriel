<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Oriel\Oriel\Schema\Component;

final class Heading extends Component
{
    public static function make(?string $content = null): static
    {
        $heading = self::instantiate();

        if ($content !== null) {
            $heading->content($content);
        }

        $heading->configure();

        return $heading;
    }

    public function content(string|Closure $content): static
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
