<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Illuminate\Support\Str;

/**
 * The label a display component shows for its value, derived from the
 * attribute name when the author never set one (ADR-0036 E1).
 *
 * Extracted from Column so a Column and an Entry share ONE derivation rather
 * than two that drift. Filament v5 has two here (Tables\Columns\Concerns and
 * Schemas\Components\Concerns each define HasLabel), which is the duplication
 * this record deliberately does not reproduce.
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
     * The exact Filament v5 column transform (ADR-0024 amendment): sentence
     * case, with the v5 dot-segment chain keeping the FIRST segment of a
     * two-segment key, so an unlabeled component reads as a Filament user
     * would expect. Always present on the wire, per the ADR-0014
     * always-present-derived-defaults precedent.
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
     * The attribute this component reads. A Column stores it as `key`, an
     * Entry as `name` (matching v5's HasName), so the derivation reaches it
     * through this rather than a shared property name that would be wrong on
     * one side.
     */
    abstract protected function stateKey(): string;
}
