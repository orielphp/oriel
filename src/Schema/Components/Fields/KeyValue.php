<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;

/**
 * An editable key-value field (ADR-0027 D8). The wire value is an object, an
 * associative map of string to string. The key, value, and add-row labels are
 * author settable with translated fallbacks (always emitted per ADR-0014), and
 * the setterless row arias ride the translations bag. reorderable() opts into
 * drag-and-keyboard row reordering. Duplicate keys are blocked in the renderer
 * (ADR-0027 D8); the builder stays neutral.
 */
final class KeyValue extends Field
{
    /**
     * The initial pairs, an associative map of string to string. An empty map
     * is the natural initial value, so it is omitted per ADR-0002 canonical
     * form (the renderer seeds the empty object).
     *
     * @param  array<array-key, mixed>|Closure  $default
     */
    public function default(array|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, []);
    }

    /**
     * ADR-0029 fill: any array fits the associative wire shape (an empty one
     * minimises away); a scalar is ignored.
     */
    protected function fillDefault(mixed $value): void
    {
        if (is_array($value)) {
            $this->default($value);
        }
    }

    /**
     * The label above the key column (Filament's keyLabel()), defaulting to the
     * localized chrome.
     */
    public function keyLabel(string|Closure $label): static
    {
        return $this->prop('keyLabel', $label);
    }

    /**
     * The label above the value column (Filament's valueLabel()), defaulting to
     * the localized chrome.
     */
    public function valueLabel(string|Closure $label): static
    {
        return $this->prop('valueLabel', $label);
    }

    /**
     * The label on the add-row button (Filament's addActionLabel()), defaulting
     * to the localized chrome.
     */
    public function addActionLabel(string|Closure $label): static
    {
        return $this->prop('addActionLabel', $label);
    }

    /**
     * Opts into drag-and-keyboard row reordering (Filament's reorderable()).
     * Omitted at its false default per ADR-0002 canonical form.
     */
    public function reorderable(bool|Closure $reorderable = true): static
    {
        return $this->propUnlessResolved('reorderable', $reorderable, false);
    }

    protected function type(): string
    {
        return 'key-value';
    }

    /**
     * The three column labels are author settable, so they stay individual
     * props with a translated fallback (ADR-0014 D3), always present on the
     * wire. The setterless row arias (remove, duplicate, and reorder when
     * reordering is on) ride the translations bag.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $props['keyLabel'] ??= $this->chrome('forms.key_value_key');
        $props['valueLabel'] ??= $this->chrome('forms.key_value_value');
        $props['addActionLabel'] ??= $this->chrome('forms.key_value_add');
        $props['translations'] = $this->rowChrome($props);

        return $props;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, string>
     */
    private function rowChrome(array $props): array
    {
        $chrome = [
            'remove' => $this->chrome('forms.key_value_remove'),
            'duplicate' => $this->chrome('forms.key_value_duplicate'),
        ];

        if (($props['reorderable'] ?? false) === true) {
            $chrome['reorder'] = $this->chrome('forms.key_value_reorder');
        }

        return $chrome;
    }
}
