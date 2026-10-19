<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\ParsesCompoundFilterState;
use Oriel\Oriel\Schema\Contracts\ParsesFilterState;

/**
 * The wire value is a string-to-string map. Column and add-row labels are author settable with
 * translated fallbacks; row arias ride the translations bag. Duplicate keys are blocked in the
 * renderer.
 */
final class KeyValue extends Field implements ParsesFilterState
{
    use ParsesCompoundFilterState;

    /**
     * An empty map is omitted; the renderer seeds {}.
     *
     * @param  array<array-key, mixed>|Closure  $default
     */
    public function default(array|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, []);
    }

    /** Fill: any array; a scalar is ignored. */
    protected function fillDefault(mixed $value): void
    {
        if (is_array($value)) {
            $this->default($value);
        }
    }

    public function keyLabel(string|Closure $label): static
    {
        return $this->prop('keyLabel', $label);
    }

    public function valueLabel(string|Closure $label): static
    {
        return $this->prop('valueLabel', $label);
    }

    /** v5's name. Unset, the key column's label stands in. */
    public function keyPlaceholder(string|Closure|null $placeholder): static
    {
        return $this->propUnlessResolved('keyPlaceholder', $placeholder, null);
    }

    /** v5's name. Unset, the value column's label stands in. */
    public function valuePlaceholder(string|Closure|null $placeholder): static
    {
        return $this->propUnlessResolved('valuePlaceholder', $placeholder, null);
    }

    public function addActionLabel(string|Closure $label): static
    {
        return $this->prop('addActionLabel', $label);
    }

    public function reorderable(bool|Closure $reorderable = true): static
    {
        return $this->propUnlessResolved('reorderable', $reorderable, false);
    }

    /**
     * Locks the keys for a known shape while values stay writable. Rendered `readonly` where v5
     * uses `disabled`, which would drop every key from the tab order. The four locks default to
     * permitted and are omitted, matching v5.
     */
    public function editableKeys(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('editableKeys', $condition, true);
    }

    /** The sibling of editableKeys() on v5's trait. */
    public function editableValues(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('editableValues', $condition, true);
    }

    public function addable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('addable', $condition, true);
    }

    public function deletable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('deletable', $condition, true);
    }

    /**
     * A filter slice: a keyed map. The generic whitelist would flatten `{env: prod}` to
     * `['prod']`, losing every key.
     *
     * @return array<string, scalar>|null
     */
    public function parseFilterState(mixed $raw): ?array
    {
        // An empty array is a list to PHP, so this also rejects the empty map.
        if (! is_array($raw) || array_is_list($raw)) {
            return null;
        }

        $pairs = [];

        foreach ($raw as $key => $value) {
            if (! is_string($key) || ! is_scalar($value)) {
                return null;
            }

            $pairs[$key] = $value;
        }

        return $pairs;
    }

    /**
     * The renderer writes a map, so a forged scalar is refused under composition.
     *
     * @return list<mixed>
     */
    protected function derivedShapeRules(): array
    {
        return ['array'];
    }

    protected function type(): string
    {
        return 'key-value';
    }

    /**
     * The three column labels are props with translated fallbacks, always present; the row arias
     * ride the translations bag.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $props['keyLabel'] ??= $this->chrome('forms.key_value_key');
        $props['valueLabel'] ??= $this->chrome('forms.key_value_value');

        // No add button, no add label.
        if (($props['addable'] ?? true) !== false) {
            $props['addActionLabel'] ??= $this->chrome('forms.key_value_add');
        } else {
            unset($props['addActionLabel']);
        }

        $props['translations'] = $this->rowChrome($props);

        return $props;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, string>
     */
    private function rowChrome(array $props): array
    {
        $chrome = [];

        // Each aria is gated on the control it names. The duplicate message is unconditional:
        // editing a key can produce a duplicate too.
        if (($props['deletable'] ?? true) !== false) {
            $chrome['remove'] = $this->chrome('forms.key_value_remove');
        }

        $chrome['duplicate'] = $this->chrome('forms.key_value_duplicate');

        if (($props['reorderable'] ?? false) === true) {
            $chrome['reorder'] = $this->chrome('forms.key_value_reorder');
        }

        return $chrome;
    }
}
