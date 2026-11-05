<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

/**
 * A read-only display of an associative array, the infolist sibling of the KeyValue field. The
 * wire value is an ordered list of `{ key, value }` pairs rather than a JSON object, so the
 * renderer assumes nothing about object-key iteration order. A null or non-array state serializes
 * as an empty list: an infolist reads whatever the record holds, and a missing attribute is a data
 * fact, not a wiring error.
 */
final class KeyValueEntry extends Entry
{
    protected ?string $keyLabel = null;

    protected ?string $valueLabel = null;

    #[\Override]
    protected function type(): string
    {
        return 'key-value-entry';
    }

    /** The column heading for the key side. */
    public function keyLabel(string $label): static
    {
        $this->keyLabel = $label;

        return $this;
    }

    /** The column heading for the value side. */
    public function valueLabel(string $label): static
    {
        $this->valueLabel = $label;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function entryDisplayProps(): array
    {
        $props = [];

        if ($this->keyLabel !== null) {
            $props['keyLabel'] = $this->keyLabel;
        }

        if ($this->valueLabel !== null) {
            $props['valueLabel'] = $this->valueLabel;
        }

        return $props;
    }

    /**
     * The ordered pair list. A non-array state, null included, serializes as an empty list rather
     * than varying the shape.
     */
    #[\Override]
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        $formatted = $this->format($value, $record);

        if (! is_array($formatted)) {
            return [];
        }

        $pairs = [];

        foreach ($formatted as $key => $item) {
            $pairs[] = ['key' => (string) $key, 'value' => $this->stringifyPairValue($item)];
        }

        return $pairs;
    }

    /**
     * A pair's value as a string: a scalar stringifies directly, and anything else falls back to
     * its JSON form rather than PHP's "Array".
     */
    private function stringifyPairValue(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value) => (string) $value,
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => '',
            default => (string) json_encode($value),
        };
    }
}
