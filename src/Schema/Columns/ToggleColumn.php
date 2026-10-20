<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Oriel\Oriel\Schema\Columns\Concerns\IsEditable;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Concerns\HasToggleAppearance;

/**
 * An inline boolean switch in a table cell, v5's ToggleColumn. The cell state is the raw value
 * cast to a boolean, and a change commits immediately: there is nothing to blur out of, which is
 * also what v5 does (no debounce anywhere). The cell is always `{ value }`, so the renderer tells
 * an editable boolean from a formatted string without consulting the column.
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
     * The toggle cell: `{ value }`, a real JSON boolean, so the renderer binds it to the switch
     * without re-deriving truthiness. A per-record decoration from the base (a closure tooltip)
     * merges on top.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return ['value' => (bool) $value] + $this->cellDecoration($value, $record) + $this->disabledCell($record);
    }
}
