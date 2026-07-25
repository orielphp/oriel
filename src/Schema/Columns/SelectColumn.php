<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Concerns\IsEditable;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Support\OptionList;

/**
 * An inline select in a table cell (ADR-0033 C2), Filament v5's SelectColumn.
 * A selection commits immediately, as it does in v5.
 *
 * Options are static only in this record: the ADR-0031 searchable and async
 * option machinery is deliberately deferred, so a cell's option list is fully
 * known at serialization. That keeps the D2 security check purely server side,
 * since the declared values are the whitelist an incoming value is compared
 * against, with no endpoint able to widen the set mid-edit.
 *
 * The cell is always structured: `{ value }` (ADR-0024 D2), carrying the raw
 * stored value rather than its label, because the renderer needs the value to
 * seed the control and resolves the label from the column's own option list.
 */
final class SelectColumn extends Column implements Editable
{
    use IsEditable;

    /** @var array<array-key, mixed>|Closure */
    private array|Closure $options = [];

    private string|Closure|null $placeholder = null;

    private bool|Closure $selectablePlaceholder = true;

    public string $type {
        get => 'select';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /**
     * The ADR-0006 option encoding, normalized through the shared OptionList:
     * an associative value-to-label map, an explicit list of value and label
     * pairs, or a plain scalar list. A Closure resolves once at serialization,
     * column level, with no record (ADR-0017 D2), so every row of a table
     * offers the same options and the whitelist is a single list.
     *
     * @param  array<array-key, mixed>|Closure  $options
     */
    public function options(array|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * The empty-selection label, Filament's placeholder. Rendered as a
     * selectable empty option unless selectablePlaceholder(false) removes it,
     * which is how a column declares that clearing the value is not allowed.
     */
    public function placeholder(string|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function selectablePlaceholder(bool|Closure $condition = true): static
    {
        $this->selectablePlaceholder = $condition;

        return $this;
    }

    /**
     * The declared option values: the ADR-0033 D2 whitelist. The application's
     * edit handler compares an incoming value against this and rejects anything
     * absent, so a client cannot write a value the column never offered. Read
     * from the builder rather than the wire, because the wire is never the
     * authority on what may be written.
     *
     * @return list<mixed>
     */
    public function optionValues(): array
    {
        return OptionList::values($this->resolveOptions());
    }

    /**
     * Whether clearing the value is permitted (ADR-0033 D2). The selectable
     * placeholder is what offers "no value" as a choice, so removing it is how
     * a column declares that its value may never be emptied; the server side
     * check reads the same flag rather than trusting the client to have hidden
     * the option.
     */
    public function allowsEmptySelection(): bool
    {
        return (bool) $this->evaluate($this->selectablePlaceholder);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $column = [...parent::toArray(), ...$this->editableWire()];

        $options = OptionList::normalize($this->resolveOptions());

        if ($options === []) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" declares no options.',
                $this->key,
            ));
        }

        $column['options'] = $options;

        $placeholder = $this->placeholder instanceof Closure
            ? $this->evaluate($this->placeholder)
            : $this->placeholder;

        if (is_string($placeholder) && $placeholder !== '') {
            $column['placeholder'] = $placeholder;
        }

        // True is the default (an empty option is offered), so only the opt-out
        // reaches the wire, per canonical minimisation.
        if (! (bool) $this->evaluate($this->selectablePlaceholder)) {
            $column['selectablePlaceholder'] = false;
        }

        return $column;
    }

    /**
     * The select cell: `{ value }` carrying the raw stored value, never the
     * formatted label, so the control seeds from the same value the whitelist
     * is expressed in.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return ['value' => $value] + $this->cellDecoration($value, $record);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function resolveOptions(): array
    {
        $options = $this->options instanceof Closure
            ? $this->evaluate($this->options)
            : $this->options;

        return is_array($options) ? $options : [];
    }
}
