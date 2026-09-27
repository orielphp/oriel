<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * The declarative chrome a field draws around its expanded items, the companion to
 * ExpandsItemSchemas, which owns the item mechanism. Here: which add, delete and reorder controls
 * exist, the add control's label and alignment, whether an item draws a header, and whether its
 * heading truncates.
 *
 * Shared, though v5 declares each member twice (on `Repeater` and `Builder`, with no common
 * trait), because Oriel ships both fields and would otherwise fork them.
 *
 * Where the names diverge, v5's win: `truncateItemLabel()` on a Repeater and
 * `truncateBlockLabel()` on a Builder, `itemHeaders()` against `blockHeaders()`. Each class
 * exposes its own v5 name and delegates to the protected setter here. The wire prop is
 * single-named, because the renderer's two adapters read one concept.
 */
trait HasItemChrome
{
    /** Null until declared: reorder is then on by default, as in v5, where it can be drawn and kept. */
    private bool|Closure|null $reorderable = null;

    private bool|Closure $reorderableWithButtons = false;

    private bool|Closure $reorderableWithDragAndDrop = true;

    private bool|Closure $addable = true;

    private bool|Closure $deletable = true;

    /** On by default, as in v5. */
    public function reorderable(bool|Closure $condition = true): static
    {
        $this->reorderable = $condition;

        return $this;
    }

    /** v5's up and down buttons, drawn beside the grip. */
    public function reorderableWithButtons(bool|Closure $condition = true): static
    {
        $this->reorderableWithButtons = $condition;

        return $this;
    }

    /** The grip, which also carries the arrow-key path, so turning it off leaves the buttons alone. */
    public function reorderableWithDragAndDrop(bool|Closure $condition = true): static
    {
        $this->reorderableWithDragAndDrop = $condition;

        return $this;
    }

    /** Off hides every control that adds an item, the duplicate included, where v5 keeps it. */
    public function addable(bool|Closure $condition = true): static
    {
        $this->addable = $condition;

        return $this;
    }

    public function deletable(bool|Closure $condition = true): static
    {
        $this->deletable = $condition;

        return $this;
    }

    /** @param  array<string, mixed>  $named */
    protected function isAddable(array $named = []): bool
    {
        return (bool) $this->evaluate($this->addable, $named);
    }

    /** @param  array<string, mixed>  $named */
    protected function isDeletable(array $named = []): bool
    {
        return (bool) $this->evaluate($this->deletable, $named);
    }

    /**
     * The reorder controls an author asked for with a plain `true`, by the name they asked with.
     * A closure is not a request the guards can refuse: it is followed instead.
     *
     * @return list<string>
     */
    protected function requestedReorder(): array
    {
        if ($this->reorderable === false) {
            return [];
        }

        return array_keys(array_filter([
            'reorderable()' => $this->reorderable === true,
            'reorderableWithButtons()' => $this->reorderableWithButtons === true,
        ]));
    }

    /**
     * Folds the flags into resolved props. `$reorderPossible` is false where a reorder could be
     * neither drawn nor kept; a plainly declared one there is refused by the caller's guards.
     * Only plain values are refused as contradictions: a closure is often a permission check, so
     * the controls follow it instead, and a header-less item folds away what only a header draws.
     *
     * @param  array<string, mixed>  $props
     * @param  array<string, bool>  $addLevers  each add-control lever, by name, and whether it was plainly declared
     * @return array<string, mixed>
     */
    protected function resolveItemControls(array $props, bool $reorderPossible, bool $reorderPlain, array $addLevers): array
    {
        if ($this->reorderable === false && $this->reorderableWithButtons === true) {
            throw new InvalidArgumentException('reorderableWithButtons() beside reorderable(false) has no reorder to draw its buttons for. Drop one of the two.');
        }

        if (($props['itemHeaders'] ?? true) === false) {
            unset($props['cloneable'], $props['collapsible'], $props['collapsed']);
        }

        $reorder = $reorderPossible && ($this->reorderable === null || (bool) $this->evaluate($this->reorderable));
        $buttons = $reorder && (bool) $this->evaluate($this->reorderableWithButtons);
        $drag = $reorder && (bool) $this->evaluate($this->reorderableWithDragAndDrop);

        if ($reorder && ! $buttons && ! $drag) {
            // Refused only when nothing a closure decides is involved; otherwise the reorder folds.
            $plain = $reorderPlain && ($this->reorderable === null || $this->reorderable === true);

            if ($plain && $this->reorderableWithButtons === false && $this->reorderableWithDragAndDrop === false) {
                throw new InvalidArgumentException('reorderableWithDragAndDrop(false) leaves no way to reorder: the grip is the only other reorder control. Add reorderableWithButtons(), or turn the reorder off with reorderable(false).');
            }

            $reorder = false;
        }

        if (! $reorder) {
            $props['reorderable'] = false;
        } elseif (! $drag) {
            $props['reorderableWithDragAndDrop'] = false;
        }

        if ($buttons) {
            $props['reorderableWithButtons'] = true;
        }

        $declared = array_keys(array_filter($addLevers));

        if ($this->addable === false && $declared !== []) {
            throw new InvalidArgumentException(sprintf(
                'addable(false) draws no control that adds an item, so %s would change nothing. Drop %s.',
                implode(' and ', $declared),
                count($declared) === 1 ? 'it' : 'them',
            ));
        }

        if (! $this->isAddable()) {
            $props['addable'] = false;
            unset($props['addActionLabel'], $props['addActionAlignment'], $props['cloneable']);
        }

        if (! $this->isDeletable()) {
            $props['deletable'] = false;
        }

        return $props;
    }

    /** The label on the add-item button, v5's name, translated by default. */
    public function addActionLabel(string|Closure $label): static
    {
        return $this->prop('addActionLabel', $label);
    }

    /**
     * Where the add control sits, v5's `addActionAlignment()`. Bounded to the three members that
     * mean something for one button, where v5 accepts its whole seven-case `Alignment`: `justify`
     * and `between` distribute several items and are refused rather than emitted as a prop the
     * renderer would ignore. `left` and `right` normalise to `start` and `end`, as v5 treats them.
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

        // Start is where the control already sits, so it is omitted at that value.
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
     * Whether each item draws its header row (v5's `itemHeaders()` on a Repeater, `blockHeaders()`
     * on a Builder). True by default, as in v5.
     *
     * v5 removes the whole header and relocates nothing, so every item control goes with it, and
     * it ships no guard: `itemHeaders(false)` beside `reorderable()` leaves an undrawable handle.
     * Oriel refuses a declared control there (guardItemHeaders()); the default reorder and removal
     * go quietly, as in v5.
     */
    protected function showItemHeaders(bool|Closure $condition): static
    {
        return $this->propUnlessResolved('itemHeaders', $condition, true);
    }

    /**
     * Whether an item's heading truncates to one line (v5's `truncateItemLabel()` and
     * `truncateBlockLabel()`). True by default, as in v5, so only `false` changes anything.
     */
    protected function truncateLabel(bool|Closure $condition): static
    {
        return $this->propUnlessResolved('truncateLabel', $condition, true);
    }

    /**
     * Refuses a header-less item that plainly declares a control only the header can draw. A
     * closure on either side is followed instead (resolveItemControls() folds the control away),
     * and the calls may arrive in either order.
     *
     * @param  array<string, bool>  $headerOnly  a field's own header-only controls, by name, plainly declared
     */
    protected function guardItemHeaders(array $headerOnly = []): void
    {
        if ($this->propValue('itemHeaders') !== false) {
            return;
        }

        $declared = [
            ...$this->requestedReorder(),
            ...array_keys(array_filter(
                [
                    'collapsible()' => $this->propValue('collapsible') === true,
                    'cloneable()' => $this->propValue('cloneable') === true,
                    ...$headerOnly,
                ],
                static fn (bool $isOn): bool => $isOn,
            )),
        ];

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
