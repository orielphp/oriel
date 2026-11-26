<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use Oriel\Oriel\Schema\Support\OptionList;
use Oriel\Oriel\Support\Contracts\HasLabel;

/**
 * The single value-formatting slot and the record-aware injection set every display closure
 * resolves through. One slot, last call wins, as in v5: date(), dateTime() and numeric() are sugar
 * over it. Decoration never folds in here.
 */
trait CanFormatState
{
    use ResolvesDisplayClosures;

    protected ?Closure $formatStateUsing = null;

    /**
     * Installs the closure that turns a raw value into its display value, evaluated with `state`,
     * `record` and the component. It overwrites whichever formatter was installed before: there is
     * one slot.
     */
    public function formatStateUsing(Closure $callback): static
    {
        $this->formatStateUsing = $callback;

        return $this;
    }

    /**
     * Turns a raw value into its display value; with no formatter it passes through unchanged. An
     * enum case, raw or returned, draws as its HasLabel label, else as what it stores, as v5's
     * formatState() does (ADR-0156).
     */
    public function format(mixed $value, mixed $record = null): mixed
    {
        $state = $this->formattedState($value, $record);

        return $state instanceof HasLabel ? $state->getLabel() : OptionList::enumValue($state);
    }

    /** The formatter's result with a case left a case, for a surface whose closures match on it or that edits what is stored. */
    protected function formattedState(mixed $value, mixed $record = null): mixed
    {
        return $this->formatStateUsing === null ? $value : $this->evaluate($this->formatStateUsing, $this->displayInjections($value, $record));
    }
}
