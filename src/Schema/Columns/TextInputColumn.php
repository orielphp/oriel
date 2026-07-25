<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Concerns\IsEditable;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;

/**
 * An inline text input in a table cell (ADR-0033 C2), Filament v5's
 * TextInputColumn.
 *
 * Commit semantics follow the verified v5 behaviour rather than a guess: v5
 * binds the input with Alpine's `x-model.lazy`, so its JS state updates on the
 * native change event only, meaning a commit fires on blur or on Enter and
 * never per keystroke. There is no debounce anywhere in v5's editable-column
 * path (the one debounce in that file governs the select's options search box,
 * not the commit), so Oriel ships none either. Escape reverting an uncommitted
 * edit is a renderer-side addition, since a cell has no other way out.
 *
 * type() is a bounded vocabulary rather than v5's pass-through string. v5
 * forwards whatever it is given straight into the HTML type attribute; Oriel
 * keeps the closed set it has styled and axe-tested, consistent with how
 * Alignment and columnSpan are bounded elsewhere.
 */
final class TextInputColumn extends Column implements Editable
{
    /** The input types the renderer styles and the axe gate has seen. */
    public const array TYPES = ['text', 'number', 'email', 'url'];

    use IsEditable;

    private string|Closure $inputType = 'text';

    private string|Closure|null $placeholder = null;

    public string $type {
        get => 'text-input';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /**
     * The HTML input type, bounded to TYPES, keeping Filament v5's method name
     * per standing rule 1. It coexists with the inherited `$type` property hook
     * (the wire discriminator, `text-input`): PHP holds methods and properties
     * in separate namespaces, so `$column->type` reads the discriminator while
     * `$column->type('number')` sets the input type. They are different things
     * with the same name because Filament named them both, and renaming either
     * would break parity in one direction or the other.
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

        // text is the default and stays off the wire.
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
     * The text-input cell: `{ value }` carrying the formatted value, so a
     * formatStateUsing on an editable column still governs what the author
     * sees in the field.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return ['value' => $this->format($value, $record)] + $this->cellDecoration($value, $record);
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
