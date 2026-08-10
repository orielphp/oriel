<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;

/**
 * The single value-formatting slot and the record-aware injection set every
 * display closure resolves through (ADR-0017 D4, extracted by ADR-0036 E1).
 *
 * One slot with last call wins, matching the verified Filament v5 semantics:
 * date(), dateTime(), and numeric() are sugar over this, not competitors to
 * it. Decoration never folds in here (ADR-0024 D1).
 */
trait CanFormatState
{
    use ResolvesDisplayClosures;

    protected ?Closure $formatStateUsing = null;

    /**
     * Installs the closure that turns a raw value into its display value,
     * evaluated with `state`, `record`, and the component itself. Calling this,
     * or any formatter built on it, overwrites whichever was installed before:
     * there is one slot, and the most recently called formatter wins.
     */
    public function formatStateUsing(Closure $callback): static
    {
        $this->formatStateUsing = $callback;

        return $this;
    }

    /**
     * Turns a raw value into its display value. With no formatter installed
     * the value passes through unchanged.
     */
    public function format(mixed $value, mixed $record = null): mixed
    {
        if ($this->formatStateUsing === null) {
            return $value;
        }

        return $this->evaluate($this->formatStateUsing, $this->displayInjections($value, $record));
    }
}
