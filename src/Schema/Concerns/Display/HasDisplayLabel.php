<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Illuminate\Support\Str;

/**
 * The label a display component shows for its value, derived from the attribute name when never
 * set. One derivation shared by a Column and an Entry; v5 has two here (Tables and Schemas each
 * define HasLabel).
 */
trait HasDisplayLabel
{
    protected ?string $label = null;

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * v5's column transform: sentence case, keeping the first segment of a two-segment dot key, so
     * an unlabelled component reads as a Filament user expects. Always present on the wire.
     */
    public function getLabel(): string
    {
        return $this->label ?? (string) Str::of($this->stateKey())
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
