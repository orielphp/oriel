<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Illuminate\Support\Str;

/**
 * A select filter (ADR-0012 D3). Like a column it is not a node: it serializes
 * into the table node's `filters` array and expresses strict equality on a real
 * column. It is closure free, so the only query it can express is
 * `where(attribute, value)`, and the value must be one of the declared options
 * or it is ignored.
 */
final class SelectFilter
{
    /** @var array<array-key, string> */
    private array $options = [];

    private ?string $attribute = null;

    private ?string $label = null;

    private function __construct(private readonly string $name) {}

    public static function make(string $name): self
    {
        return new self($name);
    }

    /**
     * The selectable options as a map of the stored value to its human label,
     * following Filament where the array keys are the values matched against the
     * column and the array values are the labels.
     *
     * @param  array<array-key, string>  $options
     */
    public function options(array $options): self
    {
        $this->options = $options;

        return $this;
    }

    /**
     * The real column the equality applies to. It defaults to the filter name,
     * following Filament, so it is only needed when the column differs.
     */
    public function attribute(?string $attribute): self
    {
        $this->attribute = $attribute;

        return $this;
    }

    public function label(?string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function column(): string
    {
        return $this->attribute ?? $this->name;
    }

    /**
     * Whether the value is one of the declared options. This is the option value
     * whitelist: a value that was not offered is ignored rather than applied
     * (ADR-0012 D3).
     */
    public function hasOption(string $value): bool
    {
        return array_key_exists($value, $this->options);
    }

    /**
     * The filter's wire object: its name, its label (the humanized name unless
     * overridden), and its options as an ordered array so the select renders in
     * declared order. The applied value is added by the table.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $options = [];

        foreach ($this->options as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        return [
            'name' => $this->name,
            'label' => $this->label ?? Str::headline($this->name),
            'options' => $options,
        ];
    }
}
