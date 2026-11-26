<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Concerns\IsEditable;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Support\OptionList;

/**
 * An inline text input in a table cell.
 *
 * A commit fires on the native change event only, on blur or Enter, never per keystroke, and has
 * no debounce, as v5's does. Escape reverting an uncommitted edit is a renderer addition, since a
 * cell has no other way out.
 *
 * type() is a bounded vocabulary rather than a pass-through string: Oriel keeps the closed set
 * it has styled and axe-tested, as Alignment and columnSpan are bounded.
 */
final class TextInputColumn extends Column implements Editable
{
    /** The input types the renderer styles and the axe gate has seen. */
    public const array TYPES = ['text', 'number', 'email', 'url'];

    use HasExtraInputAttributes;
    use IsEditable;

    private string|Closure $inputType = 'text';

    private string|Closure|null $placeholder = null;

    #[\Override]
    public string $type {
        #[\Override]
        get => 'text-input';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /**
     * The HTML input type, bounded to TYPES, under v5's method name. It coexists with the
     * inherited `$type` property hook (the wire discriminator, `text-input`) because PHP keeps
     * methods and properties in separate namespaces: `$column->type` reads the discriminator and
     * `$column->type('number')` sets the input type. v5 named both, and renaming either would
     * break parity.
     */
    public function type(string|Closure $type): static
    {
        if (is_string($type)) {
            self::assertType($type);
        }

        $this->inputType = $type;

        return $this;
    }

    public function placeholder(string|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function toArray(): array
    {
        $column = [...parent::toArray(), ...$this->editableWire()];

        $inputType = $this->inputType instanceof Closure
            ? $this->evaluate($this->inputType)
            : $this->inputType;

        if (! is_string($inputType)) {
            $inputType = 'text';
        }

        self::assertType($inputType);

        if ($inputType !== 'text') {
            $column['inputType'] = $inputType;
        }

        $placeholder = $this->placeholder instanceof Closure
            ? $this->evaluate($this->placeholder)
            : $this->placeholder;

        if (is_string($placeholder) && $placeholder !== '') {
            $column['placeholder'] = $placeholder;
        }

        return $column;
    }

    /**
     * The text-input cell: `{ value }`, the formatted value, so formatStateUsing on an editable
     * column still governs what the author sees in the field.
     */
    #[\Override]
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return ['value' => OptionList::enumValue($this->formattedState($value, $record))] + $this->cellDecoration($value, $record) + $this->disabledCell($record);
    }

    private static function assertType(string $type): void
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(sprintf(
                'A text input column type must be one of %s, got "%s".',
                implode(', ', self::TYPES),
                $type,
            ));
        }
    }
}
