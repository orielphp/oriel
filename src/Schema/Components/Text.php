<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Oriel\Oriel\Schema\Component;

final class Text extends Component
{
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

    /**
     * A Filament color name from the shared vocabulary (ADR-0008, ADR-0010).
     * In text context it maps to a foreground utility (gray to muted, danger
     * to destructive, and so on). "primary" is the default, which leaves the
     * colour inherited, so it is omitted, the same canonical rule Badge and
     * Action use. Filament precedent: TextEntry->color().
     */
    public function color(string $color): static
    {
        return $color === 'primary' ? $this : $this->prop('color', $color);
    }

    protected function type(): string
    {
        return 'text';
    }
}
