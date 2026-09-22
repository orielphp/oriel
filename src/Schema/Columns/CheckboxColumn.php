<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Oriel\Oriel\Schema\Columns\Concerns\IsEditable;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;

/**
 * An inline boolean CHECKBOX in a table cell (ADR-0094, executing ADR-0083 D3),
 * Filament v5's `CheckboxColumn`.
 *
 * THE CAPABILITY IS ToggleColumn's, AND THAT IS WHY IT WAS NEARLY REFUSED. Both
 * v5 classes extend `Column`, implement `Editable`, pull `CanBeValidated` and
 * `CanUpdateState`, and run the same `setUp()` body of `disabledClick()` then
 * `rules(['boolean'])` (`tables/src/Columns/CheckboxColumn.php:14-31`,
 * `ToggleColumn.php:22-40` at v5.8.4). No tri-state, no extra rule, no extra
 * write path; the delta is the drawn control.
 *
 * WHAT STOPPED THE REFUSAL is the cost the word "capability" hides. A
 * `role="checkbox"` and a `role="switch"` are different affordances to a screen
 * reader and to a keyboard — the checkbox has a documented `mixed` state
 * available and treats Enter as a no-op, the switch is boolean-only and toggles
 * on Enter — and an author wanting native checkbox semantics had no way to reach
 * them. The election held the row open on that ground alone and ADR-0083 D3
 * then sized it.
 *
 * Its sibling half lives on `IsEditable::name()`, which both editable boolean
 * controls gained in the same change and which is the half that closes the gap
 * this column alone would have left open: neither Oriel primitive is a native
 * input, so neither participates in an enclosing form until a name is passed.
 */
final class CheckboxColumn extends Column implements Editable
{
    use IsEditable;

    public string $type {
        get => 'checkbox';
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
        return [...parent::toArray(), ...$this->editableWire()];
    }

    /**
     * The same structured cell the toggle emits, deliberately: the renderer
     * tells the two apart by the COLUMN type, not by the cell shape, so an
     * author swapping one for the other changes no row data at all.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return ['value' => (bool) $value] + $this->cellDecoration($value, $record);
    }
}
