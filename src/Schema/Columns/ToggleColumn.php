<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Oriel\Oriel\Schema\Columns\Concerns\IsEditable;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Concerns\HasToggleAppearance;

/**
 * An inline boolean switch in a table cell (ADR-0033 C1), Filament v5's
 * ToggleColumn. The cell state is the raw value cast to a boolean, and a change
 * commits immediately through the ADR-0033 D1 dispatch: there is nothing to
 * blur out of and no ambiguity about when the author is done, which is also
 * exactly what v5 does (its Alpine component flips state on click and watches
 * it, with no debounce anywhere).
 *
 * The cell is always structured: `{ value }`, so the renderer can tell an
 * editable boolean apart from a formatted string without consulting the column
 * (ADR-0024 D2's non-text-type rule).
 */
final class ToggleColumn extends Column implements Editable
{
    use HasToggleAppearance;
    use IsEditable;

    public string $type {
        get => 'toggle';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [...parent::toArray(), ...$this->editableWire(), ...$this->toggleAppearanceProps()];
    }

    /**
     * The toggle cell: `{ value }` where value is a real JSON boolean, so the
     * renderer binds it to the switch without re-deriving truthiness from a
     * formatted string. A per-record decoration from the base (a closure
     * tooltip) merges on top.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return ['value' => (bool) $value] + $this->cellDecoration($value, $record);
    }
}
