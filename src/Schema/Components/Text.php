<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\StylesStatelessText;

/**
 * v5's Text prime. Oriel's Badge is its own node rather than a Text modifier, so a badged text is
 * `Badge::make()` around a Text.
 */
final class Text extends Component
{
    use StylesStatelessText;

    public static function make(?string $content = null): static
    {
        $text = self::instantiate();

        if ($content !== null) {
            $text->content($content);
        }

        $text->configure();

        return $text;
    }

    public function content(string|Closure $content): static
    {
        return $this->prop('content', $content);
    }

    protected function type(): string
    {
        return 'text';
    }
}
