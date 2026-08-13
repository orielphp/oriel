<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * The declarative chrome a field draws AROUND its expanded items (ADR-0063,
 * executing ADR-0062 D4).
 *
 * The companion to ExpandsItemSchemas, which owns the item MECHANISM (the clone,
 * the rename, the fill routing). What lives here is the set of props that describe
 * the furniture: the add control's label and alignment, whether an item draws a
 * header at all, and whether its heading truncates.
 *
 * WHY SHARED, WHEN v5 DOES NOT SHARE IT. Every member below is declared twice in
 * v5, once on `Repeater` and once on `Builder`, with near-identical bodies and no
 * common trait — the same hand-copying its item action factories show. Oriel ships
 * both fields, so declaring them twice here would be the per-surface fork ADR-0049
 * exists to prevent, and ADR-0016's grouping rule follows the capability rather
 * than the upstream file count.
 *
 * WHERE THE NAMES DIVERGE, v5's NAMES WIN. v5 calls the same behaviour
 * `truncateItemLabel()` on a Repeater and `truncateBlockLabel()` on a Builder, and
 * `itemHeaders()` against `blockHeaders()`. Rule 1 puts the author-facing name
 * with Filament, so each class exposes its own v5 name and both delegate to the
 * protected setter here. The WIRE prop is single-named, because the renderer's two
 * adapters read one concept and a prop named for the other field's vocabulary on
 * the node that is not that field would be a puzzle rather than a contract.
 */
trait HasItemChrome
{
    /** The label on the add-item button (Filament's name), translated by default. */
    public function addActionLabel(string|Closure $label): static
    {
        return $this->prop('addActionLabel', $label);
    }

    /**
     * Where the add control sits (Filament's `addActionAlignment()`, declared on
     * both fields at `Repeater.php:256` and `Builder.php:226`, v5.7.6).
     *
     * BOUNDED to the three members that mean something for one button, where v5
     * accepts its whole seven-case `Alignment` enum: `justify` and `between`
     * distribute several items along an axis and describe nothing about a single
     * control, so they are refused at construction rather than emitted as a prop
     * the renderer must silently ignore. That is the `filtersFormWidth()`
     * precedent (ADR-0051 D2), which refuses the two ends of the Width scale its
     * own consumer cannot use.
     *
     * `left` and `right` normalise to `start` and `end`, so equal semantics
     * serialize identically per ADR-0002 canonical form. v5 makes the same pair
     * equivalent in its own block-picker placement match.
     */
    public function addActionAlignment(Alignment|string|Closure $alignment): static
    {
        if ($alignment instanceof Closure) {
            return $this->propUnlessResolved('addActionAlignment', $alignment, Alignment::Start->value);
        }

        $value = $alignment instanceof Alignment ? $alignment : Alignment::tryFrom($alignment);

        if ($value === null) {
            throw new InvalidArgumentException(sprintf(
                'Unknown add action alignment "%s"; expected one of %s.',
                $alignment,
                implode(', ', array_map(static fn (Alignment $case): string => '"'.$case->value.'"', self::addActionAlignments())),
            ));
        }

        $normalized = match ($value) {
            Alignment::Left => Alignment::Start,
            Alignment::Right => Alignment::End,
            default => $value,
        };

        if (! in_array($normalized, self::addActionAlignments(), true)) {
            throw new InvalidArgumentException(sprintf(
                'The add action cannot be aligned "%s": it is one control, and %s distributes several along an axis. Use "start", "center" or "end".',
                $value->value,
                $value->value,
            ));
        }

        // Start is where the control already sits, so it is omitted at that value
        // per ADR-0002 canonical form.
        return $this->propUnless('addActionAlignment', $normalized->value, Alignment::Start->value);
    }

    /**
     * The three alignments one control can express, after normalisation.
     *
     * @return list<Alignment>
     */
    private static function addActionAlignments(): array
    {
        return [Alignment::Start, Alignment::Center, Alignment::End];
    }

    /**
     * Whether each item draws its header row at all (v5's `itemHeaders()` on a
     * Repeater, `blockHeaders()` on a Builder). True by default, as v5's is.
     *
     * v5 removes the whole header `div` and RELOCATES NOTHING (`Repeater.php:1641`
     * gates the block at `:1660`), so the reorder handle, the collapse toggle, the
     * clone control and the delete control all go with it. It ships no guard
     * against that: `itemHeaders(false)` beside `reorderable()` leaves a repeater
     * whose reorder state exists in Alpine and whose handle is undrawable.
     *
     * Oriel refuses that combination instead — see guardItemHeaders(). Removal is
     * the one control that goes quietly, because Oriel has no `deletable()` to
     * turn it off with, and that is stated in the docs beside the coherent use: a
     * fixed-length list, where minItems equals maxItems, has nothing to remove and
     * nothing to add.
     */
    protected function showItemHeaders(bool|Closure $condition): static
    {
        return $this->propUnlessResolved('itemHeaders', $condition, true);
    }

    /**
     * Whether an item's heading truncates to one line (v5's
     * `truncateItemLabel()` / `truncateBlockLabel()`). True by default, as v5's is.
     *
     * Purely additive here, and the checkpoint priced it wrongly in the
     * maintainer's favour: both renderers already carry `truncate`
     * unconditionally, so Oriel's shipped default ALREADY matches v5's and only
     * the `false` case is new.
     */
    protected function truncateLabel(bool|Closure $condition): static
    {
        return $this->propUnlessResolved('truncateLabel', $condition, true);
    }

    /**
     * Refuses a header-less item that still declares a control the header is the
     * only place to draw.
     *
     * Checked against RESOLVED props, since every one of these may be a closure,
     * which is why it runs from resolveProps() rather than from the setter: the
     * two calls can arrive in either order and either may resolve late.
     *
     * @param  array<string, mixed>  $props
     */
    protected function guardItemHeaders(array $props): void
    {
        if (($props['itemHeaders'] ?? true) !== false) {
            return;
        }

        $declared = array_keys(array_filter(
            [
                'reorderable()' => ($props['reorderable'] ?? false) === true,
                'collapsible()' => ($props['collapsible'] ?? false) === true,
                'cloneable()' => ($props['cloneable'] ?? false) === true,
            ],
            static fn (bool $isOn): bool => $isOn,
        ));

        if ($declared === []) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            '%s turns off the item header, but %s %s drawn there and nowhere else, so the control would be unreachable. Filament leaves it unreachable; this refuses instead. Drop one of the two.',
            $this->itemHeadersSetterName(),
            implode(' and ', $declared),
            count($declared) === 1 ? 'is' : 'are',
        ));
    }

    /** The name this field's own header setter goes by, for the guard message. */
    abstract protected function itemHeadersSetterName(): string;
}
