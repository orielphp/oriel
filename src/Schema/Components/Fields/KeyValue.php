<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\ParsesCompoundFilterState;
use Oriel\Oriel\Schema\Contracts\ParsesFilterState;

/**
 * An editable key-value field (ADR-0027 D8). The wire value is an object, an
 * associative map of string to string. The key, value, and add-row labels are
 * author settable with translated fallbacks (always emitted per ADR-0014), and
 * the setterless row arias ride the translations bag. reorderable() opts into
 * drag-and-keyboard row reordering. Duplicate keys are blocked in the renderer
 * (ADR-0027 D8); the builder stays neutral.
 */
final class KeyValue extends Field implements ParsesFilterState
{
    use ParsesCompoundFilterState;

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

    /**
     * Whether the reader may rename an existing key (Filament's
     * `editableKeys()`). Locking the keys turns the field into a fixed form over
     * a known shape — a settings map whose keys the application owns — while
     * leaving every value writable.
     *
     * v5 renders the locked key as a `disabled` input (`KeyValue.php`, the
     * `editableKeys` branch). Oriel renders it `readonly` instead, and the
     * difference is not cosmetic: a disabled input is removed from the tab order,
     * so a keyboard reader traversing a locked map would skip every key and hear
     * only a column of values with nothing naming them. `readonly` keeps the
     * field focusable and announced, and refuses the edit just as firmly.
     *
     * All four locks default to permitted and are omitted at that default per
     * ADR-0002 canonical form, matching v5's own `true` defaults.
     */
    public function editableKeys(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('editableKeys', $condition, true);
    }

    /**
     * Whether the reader may edit a value (Filament's `editableValues()`).
     *
     * NOT NAMED BY THE PARITY ROW OR THE ELECTION, and shipped anyway: it is the
     * exact sibling of `editableKeys()` on the same v5 trait, and shipping one
     * without the other would leave the pair asymmetric for no reason.
     */
    public function editableValues(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('editableValues', $condition, true);
    }

    /** Whether the add-row button is offered at all (Filament's `addable()`). */
    public function addable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('addable', $condition, true);
    }

    /** Whether a row may be removed (Filament's `deletable()`). */
    public function deletable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('deletable', $condition, true);
    }

    /**
     * A filter slice: the field's own wire shape, a keyed map (ADR-0094).
     *
     * THE MEMBER A GUARD KEYED ON THE OTHER TWO WOULD HAVE MISSED, and the
     * worst of the three: this field owns no subtree state, so nothing about it
     * looked compound, and the generic whitelist's list branch flattened
     * `{env: prod, tier: gold}` to `['prod', 'gold']` — every key gone, and the
     * filter still reading as applied.
     *
     * @return array<string, scalar>|null
     */
    public function parseFilterState(mixed $raw): ?array
    {
        // An empty array is a LIST to PHP, so the guard below also rejects the
        // empty map and there is no emptiness check after the loop — unlike the
        // two list-shaped fields, where an empty list passes this test.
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

        // The add button's label only means something when there is an add
        // button, so addable(false) takes it off the wire with it — the same
        // canonical-form rule that drops an icon colour with no icon (ADR-0060)
        // and a chart colour with no chart (ADR-0059).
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

        // Each aria is gated on the affordance it names, so a locked field does
        // not ship strings for controls it never draws (ADR-0060). The order is
        // the one the pre-ADR-0060 wire already had, so an untuned field stays
        // byte identical. The duplicate message is unconditional: a duplicate key
        // is reachable by editing one as readily as by adding one.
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
