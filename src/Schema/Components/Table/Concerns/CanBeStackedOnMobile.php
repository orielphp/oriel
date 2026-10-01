<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * v5's CanBeStackedOnMobile: below the sm breakpoint every row draws as a block of label and
 * value pairs, the header row gives its sort and select-all controls to a block above the body.
 * Resolved once per table, as striped() is; the width is the reader's, so the server only sends the
 * flag and the renderer decides when it applies.
 */
trait CanBeStackedOnMobile
{
    private bool|Closure $stackedOnMobile = false;

    public function stackedOnMobile(bool|Closure $condition = true): static
    {
        $this->stackedOnMobile = $condition;

        return $this;
    }

    public function isStackedOnMobile(): bool
    {
        return (bool) $this->evaluate($this->stackedOnMobile);
    }

    /**
     * v5 accepts stackedOnMobile() on a columns-layout table, whose records are already blocks, and
     * draws nothing different; refused here, as striped() is in that mode.
     */
    private function guardStackedOnMobile(): void
    {
        if ($this->isStackedOnMobile() && $this->hasColumnsLayout()) {
            throw new InvalidArgumentException(
                'This table calls stackedOnMobile() and declares layout columns: columns-layout mode already draws each record as a block, so there is nothing to stack. Filament accepts the call here and changes nothing. Drop one or the other.',
            );
        }
    }
}
