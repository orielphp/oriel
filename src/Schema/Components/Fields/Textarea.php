<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;

/**
 * A multi-line free-text field (ADR-0005), extended with the ADR-0060 tuners.
 *
 * `cols()` IS NOT PORTED, and it is the one omission in this row that is a
 * finding rather than a preference. v5 writes a real `cols` attribute
 * (`Textarea.php:92`), and its own shipped stylesheet then applies `w-full` to
 * every textarea inside `.fi-fo-textarea` unconditionally
 * (`packages/forms/resources/css/components/textarea.css:5`), so the attribute
 * can never affect the rendered width: the control is always as wide as its
 * column. Reproducing it would ship a setter whose only observable effect is a
 * DOM attribute nobody reads, which is the line the project doctrine draws
 * against v5's inert controls. Width is expressed here the way every other
 * Oriel field expresses it, through the ADR-0028 grid's `columnSpan()`.
 */
final class Textarea extends TextField
{
    public function rows(int $rows): static
    {
        return $this->prop('rows', $rows);
    }

    /**
     * Grows the control to fit its content as the reader types (Filament's
     * `autosize()`), so a long message stops needing a scroll inside a box.
     *
     * v5 does this in Alpine — a `ResizeObserver` plus `scrollHeight` arithmetic
     * in `packages/forms/resources/js/components/textarea.js` — and pairs it with
     * a `resize-none` rule so the manual grab handle disappears. Oriel reaches
     * the same behaviour through the CSS `field-sizing: content` property
     * instead, which is a one-line declaration with no observer, no timer and no
     * layout read; where it is unsupported the control simply keeps its `rows()`
     * height, which is the pre-autosize rendering rather than a broken one.
     *
     * `rows()` keeps its meaning under it: v5 treats the row count as the
     * MINIMUM height an autosizing textarea starts from, and so does this.
     *
     * Omitted at its false default per ADR-0002 canonical form.
     */
    public function autosize(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('autosize', $condition, false);
    }

    protected function type(): string
    {
        return 'textarea';
    }
}
