<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\GuardsApplicationValues;

/**
 * A column drawn by an application's own Vue component, the table cell twin of `Custom`.
 * `CustomColumn::make('progress')->component('acme:progress-bar')->props(['max' => 100])` names the
 * component under the same namespaced key rule as `Custom` and `CustomField`; the renderer looks it
 * up in the registry the host passes to it.
 *
 * The cell is `{ value, props? }`: the column's formatted state and the per record props. Markup
 * never crosses the wire, so props are data, held to the same wire rules as a `Custom` node's, and
 * a closure inside a props array is refused because nothing would resolve it.
 */
final class CustomColumn extends Column
{
    use GuardsApplicationValues;

    /** The names the renderer sets itself on the component, so a prop may not take them. */
    private const array RESERVED_PROPS = ['value', 'rowKey'];

    private ?string $component = null;

    /** @var array<string, mixed>|Closure */
    private array|Closure $cellProps = [];

    #[\Override]
    public string $type {
        #[\Override]
        get => 'custom';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /** The namespaced registry key of the Vue component that draws the cell, such as `acme:progress-bar`. */
    public function component(string $type): static
    {
        $this->component = self::guardType($type);

        return $this;
    }

    /**
     * Data for the component beside the cell state, as an array or a closure over `state`, `record`
     * and `column` evaluated once per row. A prop named `value` or `rowKey` is refused, since the
     * renderer passes the state and the row key under those names.
     *
     * @param  array<string, mixed>|Closure  $props
     */
    public function props(array|Closure $props): static
    {
        $this->cellProps = is_array($props) ? $this->guardedProps($props) : $props;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function toArray(): array
    {
        if ($this->component === null) {
            throw new InvalidArgumentException(sprintf('The custom column "%s" needs the component that draws it: call component(\'acme:progress-bar\') with your own namespaced registry key.', $this->key));
        }

        return parent::toArray() + ['component' => $this->component];
    }

    #[\Override]
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        $cell = ['value' => $this->format($value, $record)];
        $props = $this->guardedProps($this->cellProps instanceof Closure ? $this->evaluateForRecord($this->cellProps, $value, $record) : $this->cellProps);

        if ($props !== []) {
            $cell['props'] = $props;
        }

        return $cell + $this->cellDecoration($value, $record);
    }

    /**
     * @return array<string, mixed>
     */
    private function guardedProps(mixed $props): array
    {
        if (! is_array($props)) {
            throw new InvalidArgumentException(sprintf('The props of the custom column "%s" must be an array of named values, %s given.', $this->key, get_debug_type($props)));
        }

        foreach ($props as $name => $value) {
            if (! is_string($name) || $name === '') {
                throw new InvalidArgumentException(sprintf('The props of the custom column "%s" must be named: every key is a non-empty string.', $this->key));
            }

            if (in_array($name, self::RESERVED_PROPS, true)) {
                throw new InvalidArgumentException(sprintf('The prop "%s" of the custom column "%s" is set by the renderer (%s), so pick another name.', $name, $this->key, implode(', ', self::RESERVED_PROPS)));
            }

            self::guardPropValue($name, $value, $name);

            $closure = $value instanceof Closure;

            if (is_array($value)) {
                array_walk_recursive($value, static function (mixed $leaf) use (&$closure): void {
                    $closure = $closure || $leaf instanceof Closure;
                });
            }

            if ($closure) {
                throw new InvalidArgumentException(sprintf('The prop "%s" of the custom column "%s" holds a closure, which nothing resolves inside a cell. Return the value from a props() closure instead.', $name, $this->key));
            }
        }

        return $props;
    }
}
