<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The label a display component shows for its value, derived from the attribute name when never
 * set. One derivation shared by a Column and an Entry; v5 has two here (Tables and Schemas each
 * define HasLabel).
 */
trait HasDisplayLabel
{
    protected string|Closure|null $label = null;

    /**
     * A closure resolves each time the label is read, with no record: a label belongs to the
     * component, not to a row, so a closure asking for `$record` is refused as any other
     * unresolvable parameter is.
     */
    public function label(string|Closure $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * v5's column transform: sentence case, keeping the first segment of a two-segment dot key, so
     * an unlabelled component reads as a Filament user expects. Always present on the wire. A
     * closure that resolves to null falls back to that derivation.
     */
    public function getLabel(): string
    {
        $label = $this->evaluate($this->label);

        if ($label !== null && ! is_string($label)) {
            throw new InvalidArgumentException(sprintf('A label closure on "%s" must resolve to a string or null, got %s.', $this->stateKey(), get_debug_type($label)));
        }

        return $label ?? (string) Str::of($this->stateKey())
            ->beforeLast('.')
            ->afterLast('.')
            ->kebab()
            ->replace(['-', '_'], ' ')
            ->ucfirst();
    }

    /**
     * The attribute this component reads. A Column stores it as `key` and an Entry as `name` (v5's
     * HasName), so the derivation reaches it through this.
     */
    abstract protected function stateKey(): string;
}
