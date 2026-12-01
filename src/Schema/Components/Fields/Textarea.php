<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeAutocompleted;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;

/**
 * `cols()` is not ported: the stylesheet forces the textarea to full width, so the attribute
 * would never affect the render. Width comes from the grid's columnSpan().
 */
final class Textarea extends TextField
{
    use CanBeAutocompleted;
    use HasExtraInputAttributes;

    public function rows(int|Closure $rows): static
    {
        return $this->prop('rows', $rows);
    }

    /**
     * Grows to fit its content via CSS `field-sizing: content`; unsupported browsers keep the
     * rows() height. rows() stays the minimum height, as in v5.
     */
    public function autosize(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('autosize', $condition, false);
    }

    #[\Override]
    protected function type(): string
    {
        return 'textarea';
    }
}
