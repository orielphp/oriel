<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Oriel\Oriel\Schema\Columns\Concerns\IsEditable;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Concerns\HasToggleAppearance;

/**
 * An inline boolean switch in a table cell. The cell state is the raw value cast to a boolean, and
 * a change commits immediately: there is nothing to blur out of, as in v5. The cell is always `{
 * value }`, so the renderer tells an editable boolean from a formatted string without consulting
 * the column.
 */
final class ToggleColumn extends Column implements Editable
{
    use HasToggleAppearance;
    use IsEditable;

    #[\Override]
    public string $type {
        #[\Override]
        get => 'toggle';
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
        return [...parent::toArray(), ...$this->editableWire(), ...$this->toggleAppearanceProps()];
    }

    /**
     * The toggle cell: `{ value }`, a real JSON boolean, so the renderer binds it to the switch
     * without re-deriving truthiness. A per-record decoration from the base (a closure tooltip)
     * merges on top.
     */
    #[\Override]
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return ['value' => (bool) $value] + $this->cellDecoration($value, $record) + $this->disabledCell($record);
    }
}
