<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;

/**
 * Renders a value as a colour swatch, shared by ColorColumn and ColorEntry. The cell is always `{
 * value, label }`: the raw colour the renderer paints and the swatch's accessible name.
 *
 * Two divergences from v5, both corrections. v5's swatch is a bare coloured div with no accessible
 * name at all, so it cannot pass axe. Oriel always emits one, defaulting to the colour value,
 * overridable per record through alt(); the method name follows ImageColumn and the wire key
 * `label` follows IconColumn's screen-reader text. And the renderer draws a border ring
 * unconditionally, since v5's ringless swatch renders white invisibly on a light table and
 * near-black invisibly in dark.
 *
 * Copying comes from the shared CanBeCopied; the rule that a copyable element is interactive lives
 * in HasDisplayInteraction.
 */
trait HasColorSwatchDisplay
{
    use CanBeCopied;

    protected string|Closure|null $alt = null;

    /**
     * The swatch's accessible name. A static string names every swatch in the column alike, which
     * is rarely useful; a Closure is per record with the standard injections. Unset, the name is
     * the colour value.
     */
    public function alt(string|Closure|null $alt): static
    {
        $this->alt = $alt;

        return $this;
    }

    /**
     * The static copy configuration, the whole of a swatch's static config: everything else is per
     * record.
     *
     * @return array<string, mixed>
     */
    protected function colorSwatchDisplayProps(): array
    {
        return $this->copyDisplayProps();
    }

    /**
     * The colour cell: `{ value, label }`, plus the base's per-record decoration (a Closure
     * tooltip or url). Always structured, because a bare colour string could not carry its
     * accessible name.
     */
    protected function serializeColorSwatchCell(mixed $value, mixed $record = null): mixed
    {
        $colour = $this->stringOrNull($this->format($value, $record)) ?? '';

        // Always present and never empty, since an unnamed swatch is the defect this trait avoids.
        // A static alt names every row alike, a Closure names each from its record, and either
        // resolving to nothing falls back to the colour value.
        $label = match (true) {
            $this->alt instanceof Closure => $this->stringOrNull($this->evaluateForRecord($this->alt, $value, $record)) ?? $colour,
            is_string($this->alt) => $this->alt,
            default => $colour,
        };

        return ['value' => $colour, 'label' => $label] + $this->cellDecoration($value, $record);
    }

    /**
     * The colour cell: `{ value, label }`, plus the base's per-record decoration. Wired through
     * the trait so ColorColumn and ColorEntry cannot drift.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return $this->serializeColorSwatchCell($value, $record);
    }
}
