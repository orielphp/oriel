<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * Zebra striping for a table's rows (ADR-0071), following Filament v5's
 * `Table\Concerns\CanBeStriped` in name, signature and effect.
 *
 * v5 stripes every SECOND row rather than every other one starting from the
 * first: `$isRecordRowStriped` is initialised false and toggled after each row
 * closes, so the first row is bare and the second carries `fi-striped`
 * (`tables/resources/views/index.blade.php:1999,2207,2223,2436`, v5.7.6). It
 * also RESETS at every group header, so each group starts bare, which is the
 * behaviour a reader would expect and is reproduced here.
 *
 * The flag is Closure-evaluatable exactly as v5's is, and it is resolved once at
 * serialization rather than per row: striping is a property of the table, not of
 * a record, and the per-record question is `recordClasses()`.
 */
trait CanBeStriped
{
    private bool|Closure $striped = false;

    /**
     * Draw every second row on a tinted background (v5's `striped()`).
     */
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
     * v5 does not stripe a columns-layout table: the striping class lives only
     * on the classic `<table>` row, and the `<div role="listitem">` the layout
     * mode renders instead has no `fi-striped` key in its class array at all
     * (`index.blade.php:1227-1233` against `:2220-2225`). v5 accepts the call
     * anyway and silently does nothing with it; Oriel refuses it, for the same
     * reason it refuses `toggleable()` and `fixed()` in that mode.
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
