<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;

/**
 * A multi-line text field. `cols()` is not ported: v5's stylesheet forces the textarea to full
 * width, so the attribute never affects the render. Width comes from the grid's columnSpan().
 */
final class Textarea extends TextField
{
    use HasExtraInputAttributes;

    public function rows(int|Closure $rows): static
    {
        return $this->prop('rows', $rows);
    }

    /**
     * Grows to fit its content via CSS `field-sizing: content` (v5 uses a ResizeObserver);
     * unsupported browsers keep the rows() height. rows() stays the minimum height, as in v5.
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
