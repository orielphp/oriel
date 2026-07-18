<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;

/**
 * A column that renders an image per row as a plain img (ADR-0024 D5). Oriel
 * uses a bare img rather than a vendored component because shadcn-vue has no
 * generic image primitive and a plain img gives first class control of the alt
 * attribute the axe gate depends on.
 *
 * Alternative text is required by design, a deliberate divergence from Filament
 * (which never emits alt): alt defaults to the column label so it is never empty
 * and the gate is safe out of the box, and alt() overrides it with per record
 * text. The cell is always structured: `{ value, alt }`, where value is the
 * image source (ADR-0024 D2).
 */
final class ImageColumn extends Column
{
    protected bool|Closure $circular = false;

    protected ?string $size = null;

    protected string|Closure|null $alt = null;

    public string $type {
        get => 'image';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /**
     * Renders the image in a circle (a rounded class in the renderer). Column
     * wide, resolved once at serialization.
     */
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
     * The alternative text, a static string shown for every row or a per record
     * closure evaluated with `state`, `record`, and `column`. When unset it
     * defaults to the column label, or the column key when there is no label, so
     * the alt is never empty.
     */
    public function alt(string|Closure $alt): static
    {
        $this->alt = $alt;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $column = parent::toArray();

        if ((bool) $this->evaluate($this->circular)) {
            $column['circular'] = true;
        }

        if ($this->size !== null) {
            $column['size'] = $this->size;
        }

        return $column;
    }

    /**
     * The image cell: `{ value, alt }`. value is the (formatted) image source
     * and alt is always present and non-empty. Always structured (ADR-0024 D2).
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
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
        // falls back to the label or key rather than emitting an empty alt.
        return $this->label ?? $this->key;
    }
}
