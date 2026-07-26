<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;

/**
 * Rendering a value as an image (ADR-0024 D5, extracted by ADR-0036 E1),
 * shared by ImageColumn and ImageEntry.
 *
 * Alternative text is REQUIRED by design, a deliberate divergence from
 * Filament, which never emits alt: alt defaults to the label so it is never
 * empty and the axe gate is safe out of the box, and alt() overrides it with
 * per record text. The cell is always structured: `{ value, alt }`, where
 * value is the image source.
 */
trait HasImageDisplay
{
    protected bool|Closure $circular = false;

    protected ?string $size = null;

    protected string|Closure|null $alt = null;

    /** Renders the image in a circle. Resolved once at serialization. */
    public function circular(bool|Closure $condition = true): static
    {
        $this->circular = $condition;

        return $this;
    }

    public function size(?string $size): static
    {
        $this->size = $size;

        return $this;
    }

    /**
     * The alternative text, a static string or a per record closure. When unset
     * it falls back to the label, or the attribute name when there is no label,
     * so the alt is never empty.
     */
    public function alt(string|Closure $alt): static
    {
        $this->alt = $alt;

        return $this;
    }

    /**
     * The static image configuration on the wire.
     *
     * @return array<string, mixed>
     */
    protected function imageDisplayProps(): array
    {
        $props = [];

        if ((bool) $this->evaluate($this->circular)) {
            $props['circular'] = true;
        }

        if ($this->size !== null) {
            $props['size'] = $this->size;
        }

        return $props;
    }

    /**
     * The image cell: `{ value, alt }`. value is the formatted image source and
     * alt is always present and non-empty.
     */
    protected function serializeImageCell(mixed $value, mixed $record = null): mixed
    {
        return [
            'value' => $this->format($value, $record),
            'alt' => $this->resolveAlt($value, $record),
        ];
    }

    private function resolveAlt(mixed $value, mixed $record): string
    {
        if ($this->alt instanceof Closure) {
            $alt = $this->stringOrNull($this->evaluateForRecord($this->alt, $value, $record));

            if ($alt !== null && $alt !== '') {
                return $alt;
            }
        } elseif (is_string($this->alt)) {
            return $this->alt;
        }

        // The alt is required by design, so a missing or unusable closure value
        // falls back to the label or the raw attribute name rather than
        // emitting an empty alt. The RAW name, not the derived label, because
        // that is what shipped and the fixtures record it.
        return $this->label ?? $this->stateKey();
    }
}
