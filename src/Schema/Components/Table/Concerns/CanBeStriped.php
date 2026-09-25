<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * v5's CanBeStriped: every second row, the first bare, resetting at each group header, as in v5.
 * Resolved once per table; the per-record question is recordClasses().
 */
trait CanBeStriped
{
    private bool|Closure $striped = false;

    public function striped(bool|Closure $condition = true): static
    {
        $this->striped = $condition;

        return $this;
    }

    public function isStriped(): bool
    {
        return (bool) $this->evaluate($this->striped);
    }

    /**
     * v5 accepts striped() on a columns-layout table and draws nothing; refused here, as
     * toggleable() and fixed() are in that mode.
     */
    private function guardStriping(): void
    {
        if ($this->isStriped() && $this->hasColumnsLayout()) {
            throw new InvalidArgumentException(
                'This table is striped(), but it declares layout columns: columns-layout mode renders no table rows to stripe. Filament accepts the call here and draws nothing.',
            );
        }
    }
}
