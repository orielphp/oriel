<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Oriel\Oriel\Schema\Columns\Concerns\IsEditable;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;

/**
 * An inline boolean checkbox in a table cell.
 *
 * The capability is ToggleColumn's, with the same `setUp()` of `disabledClick()` and
 * `rules(['boolean'])`. The difference is the drawn control, which matters to assistive
 * technology: a `role="checkbox"` has a `mixed` state and treats Enter as a no-op, while a
 * `role="switch"` is boolean-only and toggles on Enter.
 *
 * Neither Oriel primitive is a native input, so neither joins an enclosing form until
 * `IsEditable::name()` passes a name.
 */
final class CheckboxColumn extends Column implements Editable
{
    use HasExtraInputAttributes;
    use IsEditable;

    #[\Override]
    public string $type {
        #[\Override]
        get => 'checkbox';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /** v5's setUp() default: `rules(['boolean'])`, which an author's rules() replaces. */
    #[\Override]
    protected function configure(): void
    {
        $this->rules(['boolean']);

        parent::configure();
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function toArray(): array
    {
        return [...parent::toArray(), ...$this->editableWire()];
    }

    /**
     * The toggle's cell shape: the renderer tells the two apart by column type, so swapping one
     * for the other changes no row data.
     */
    #[\Override]
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return ['value' => (bool) $value] + $this->cellDecoration($value, $record) + $this->disabledCell($record);
    }
}
