<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;

/**
 * The ADR-0024 D2 value shape, extracted by ADR-0036 E1 so a Column cell and
 * an Entry value are produced by one rule rather than two.
 *
 * Scalar by default; a structured object only when the component resolves a
 * per record decoration for it, or is a non text type that overrides this to
 * emit its own shape. That rule is why every frozen fixture carrying a plain
 * text table stayed byte identical when decorations shipped, and it is why an
 * entry can reuse the renderer's existing cell component untouched.
 */
trait SerializesDisplayValue
{
    /**
     * The wire value: the formatted value as a scalar, or
     * `{ value, ...decoration }` when a per record decoration resolves.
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
     * The per record decoration, evaluated from the RAW state rather than the
     * formatted one, so a closure sees what the record actually holds. The
     * base contributes a closure tooltip and a closure url; a subclass appends
     * its own record aware keys. A static decoration is not here: it rides the
     * component definition instead, leaving the value a scalar.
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

        // A per-record url. A Closure resolving to null for this record simply
        // omits the key, so one value renders unlinked while its siblings link,
        // exactly as a Closure tooltip does.
        if ($this->url instanceof Closure) {
            $url = $this->stringOrNull($this->evaluateForRecord($this->url, $value, $record));

            if ($url !== null) {
                $decoration['url'] = $url;
            }
        }

        return $decoration;
    }
}
