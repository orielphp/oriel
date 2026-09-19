<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\StylesStatelessText;

/**
 * A run of text anywhere in a schema: v5's `Text` prime.
 *
 * ORIEL SPLITS `badge()` OFF INTO ITS OWN NODE, and that divergence predates
 * this record. v5 makes a badge a MODIFIER on Text (`Text::badge()`), so a
 * badged Text carries every tuner below; here a `Badge` is its own node whose
 * label is a child Text, so the same result is composition — `Badge::make()`
 * around `Text::make($label)->icon(...)` — and the tuners live in one place
 * rather than two.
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
