<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;

/**
 * The value shape, one rule for a Column cell and an Entry value. Scalar by default; a structured
 * object only when the component resolves a per-record decoration, or is a non-text type that
 * overrides this with its own shape. That is why an entry can reuse the renderer's cell component
 * untouched.
 */
trait SerializesDisplayValue
{
    /**
     * The wire value: the formatted value as a scalar, or `{ value, ...decoration }` when a
     * per-record decoration resolves.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        $formatted = $this->format($value, $record);
        $decoration = $this->cellDecoration($value, $record);

        if ($decoration === []) {
            return $formatted;
        }

        return ['value' => $formatted] + $decoration;
    }

    /**
     * The per-record decoration, evaluated from the raw state so a closure sees what the record
     * holds. The base contributes a closure tooltip and a closure url; a subclass appends its own
     * record-aware keys. A static decoration rides the component definition instead, leaving the
     * value a scalar.
     *
     * @return array<string, mixed>
     */
    protected function cellDecoration(mixed $value, mixed $record): array
    {
        $decoration = [];

        if ($this->tooltip instanceof Closure) {
            $tooltip = $this->stringOrNull($this->evaluateForRecord($this->tooltip, $value, $record));

            if ($tooltip !== null) {
                $decoration['tooltip'] = $tooltip;
            }
        }

        // A per-record url. A Closure resolving to null omits the key, so one value renders
        // unlinked while its siblings link, as a Closure tooltip does.
        if ($this->url instanceof Closure) {
            $url = $this->stringOrNull($this->evaluateForRecord($this->url, $value, $record));

            if ($url !== null) {
                $decoration['url'] = $url;
            }
        }

        return $decoration + $this->recordAttributeDecoration($value, $record);
    }

    /**
     * The cell, input, image and content bags whose closures ask for the record or the state. Each
     * resolves here, per row, and rides that row's cell value; a bag no closure reads stays on the
     * column definition and costs this row nothing.
     *
     * @return array<string, object>
     */
    private function recordAttributeDecoration(mixed $value, mixed $record): array
    {
        $decoration = [];

        foreach (['cell' => 'extraCellAttributes', 'input' => 'extraInputAttributes', 'img' => 'extraImgAttributes', 'content' => 'extraAttributes'] as $slot => $prop) {
            if (! $this->extraAttributesReadRecord($slot)) {
                continue;
            }

            $bag = $this->resolvedExtraAttributes($slot, [...$this->displayInjections($value, $record), 'rawState' => $value]);

            if ($bag !== []) {
                $decoration[$prop] = (object) $bag;
            }
        }

        return $decoration;
    }
}
