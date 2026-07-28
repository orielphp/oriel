<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Repeater\RepeaterItem;

/**
 * A field holding an ordered list of rows, each row a schema of its own
 * (ADR-0043).
 *
 * THE NODE SHAPE (N1). The server EXPANDS the items it knows about, exactly as
 * every other node is resolved: an item's fields are ordinary field nodes named
 * `items.0.title`, so closures, defaults, `fill()`, async Selects and every
 * display concern keep working without the client learning anything new. What is
 * new is one thing only: a blank TEMPLATE subtree in a named `template` slot,
 * because the client can add an item with no round trip and therefore needs a
 * description of an item that does not exist yet. The protocol schema did not
 * change to allow it; `slots` already accepts any kebab-case region.
 *
 * THE INDEX IS THE NAME (N2). A template field is named with Laravel's own
 * wildcard, `items.*.title`, which is deliberately one string doing three jobs:
 * it is the rule key an author writes, the Precognition pattern a wizard step
 * must send, and the blueprint the client instantiates by substituting an index.
 *
 * Where this differs from Filament v5, and why. v5 keys items by `Str::uuid()`
 * and threads that uuid into every child's state path, so a validation error
 * comes back keyed by uuid and survives a reorder for free. It can do that
 * because Livewire holds the item identity server-side between requests. Oriel
 * has no such moment: the request that submits is the only one, so the identity
 * lives client-side and the client is what maps a returned index back to the item
 * that occupied it at submit time. The stored value is the same in both, a plain
 * ordered list, because v5 throws its uuid keys away on dehydrate too.
 */
final class Repeater extends Field
{
    /**
     * The wildcard segment a template field's name carries in place of an index.
     * Laravel's own, so the template's names are already the rule keys.
     */
    public const string INDEX_WILDCARD = '*';

    /**
     * The declared per-item schema, held apart from Component's own $children
     * for the ADR-0036 RepeatableEntry reason: these are a TEMPLATE, cloned once
     * per item and renamed against that item's index, never serialized as
     * themselves. $children is what the expansion writes into.
     *
     * @var list<Component>
     */
    private array $itemSchema = [];

    /**
     * The record rows a fill() supplied, or null when none did. Null and an
     * empty list mean different things: null falls back to defaultItems, an
     * empty list is a record that genuinely has no rows.
     *
     * @var list<array<string, mixed>>|null
     */
    private ?array $itemState = null;

    private int $defaultItems = 1;

    /**
     * Held off the props bag deliberately. Component's resolveProps() evaluates
     * every stored prop with only the record in scope, and this closure needs
     * the ITEM's state, which nothing outside itemFor() knows.
     */
    private string|Closure|null $itemLabel = null;

    /**
     * The schema of ONE item, Filament's own name and position.
     *
     * Nesting is refused here rather than at serialization so the stack trace
     * names the offending call (I2). The index-stable routing generalises to a
     * nested case in principle, `items.0.rows.2.x` being just a longer path, but
     * a reorder inside a reorder and the two-level Precognition pattern are
     * untested, so v1 refuses rather than shipping a guess.
     *
     * @param  array<Component>  $components
     */
    public function schema(array $components): static
    {
        foreach ($components as $component) {
            foreach ($component->subtreeComponents() as $descendant) {
                if ($descendant instanceof self) {
                    throw new InvalidArgumentException('A Repeater cannot nest another Repeater in v1: index-stable error routing across two levels is unverified, so it is refused rather than guessed at.');
                }
            }
        }

        $this->itemSchema = array_values($components);

        return $this;
    }

    /**
     * How many blank items an unfilled repeater starts with. v5's default is 1
     * and so is this one.
     *
     * It never reaches the wire: the server has already expanded that many
     * items, so a client that also read the number would be reading a fact it is
     * looking straight at.
     */
    public function defaultItems(int $count): static
    {
        if ($count < 0) {
            throw new InvalidArgumentException('defaultItems() cannot be negative; a repeater starts with zero items or more.');
        }

        $this->defaultItems = $count;

        return $this;
    }

    /** The fewest items the reader may leave. A client affordance; the FormRequest enforces (ADR-0005). */
    public function minItems(int|Closure $count): static
    {
        return $this->prop('minItems', $count);
    }

    /** The most items the reader may add. A client affordance; the FormRequest enforces (ADR-0005). */
    public function maxItems(int|Closure $count): static
    {
        return $this->prop('maxItems', $count);
    }

    /** Opts into drag-and-keyboard item reordering (Filament's name). */
    public function reorderable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('reorderable', $condition, false);
    }

    /** Opts items into collapsing (Filament's name). */
    public function collapsible(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('collapsible', $condition, false);
    }

    /**
     * Starts every item collapsed. As in v5, asking for this implies
     * collapsible(): a collapsed item nobody can expand is an inert control.
     */
    public function collapsed(bool|Closure $condition = true): static
    {
        $this->propUnlessResolved('collapsed', $condition, false);

        return $condition === false ? $this : $this->collapsible();
    }

    /** Opts into a per-item duplicate control (Filament's name). */
    public function cloneable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('cloneable', $condition, false);
    }

    /**
     * A heading for each item, resolved against THAT item's state, so the
     * closure receives the row rather than the whole field's value. It rides the
     * item node it belongs to rather than this field's props, because there is
     * one per item and only the item knows which.
     *
     * The closure receives `state` (the row) and `index` (zero based, or null
     * for the template, which occupies no position). v5 injects the same pair
     * (`Repeater::getItemLabel()`), and without `index` a positional label was
     * not expressible server side at all.
     *
     * Null is accepted, and so is a closure that returns null, matching v5's
     * `string | Htmlable | Closure | null`. An item with no resolved label
     * carries no label prop, and the renderer draws its positional fallback
     * rather than a blank heading.
     *
     * A closure resolves against the state the SERVER knew. Oriel makes no per
     * keystroke round trip (ADR-0027 D2), so unlike v5 with `live()` the
     * heading does not follow what the reader types; see docs/14-repeater.md.
     */
    public function itemLabel(string|Closure|null $label): static
    {
        $this->itemLabel = $label;

        return $this;
    }

    /** The label on the add-item button (Filament's name), translated by default. */
    public function addActionLabel(string|Closure $label): static
    {
        return $this->prop('addActionLabel', $label);
    }

    /**
     * ADR-0029 fill. A repeater's record value is a list of rows, and anything
     * else is ignored under the fill tolerance contract rather than guessed at:
     * record state legitimately carries shapes the form does not show.
     *
     * Each row's values are NOT written onto the node here. They are kept and
     * routed through each cloned field's own fillDefault() at expansion time,
     * which is the whole reason items are cloned components rather than copied
     * nodes: only a FileUpload knows a stored path has to become a retained
     * token, and only a Checkbox knows a bool becomes an int.
     */
    protected function fillDefault(mixed $value): void
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return;
        }

        $rows = array_values(array_filter($value, static fn (mixed $row): bool => is_array($row)));

        /** @var list<array<string, mixed>> $rows */
        $this->itemState = $rows;
    }

    protected function type(): string
    {
        return 'repeater';
    }

    /**
     * The expansion happens here, for the reason ADR-0036's RepeatableEntry
     * records: a nested node is serialized through Component's private
     * toNodeGuarded(), which calls resolveProps() polymorphically BEFORE it
     * reads slots and children, and reads them only after. So swapping in the
     * resolved items and the template here is what makes the expansion take
     * effect at any depth. It is rebuilt from the declared schema every call,
     * never from the last call's items, which is what keeps a second
     * serialization byte-identical to the first.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        if ($this->itemSchema === []) {
            throw new InvalidArgumentException('Repeater::make(\''.($this->fieldName() ?? '').'\') requires schema(): a repeater with no item schema is a control with nothing to repeat.');
        }

        $rows = $this->itemState ?? array_fill(0, $this->defaultItems, []);

        // Reached past this class's own schema() override, so the children
        // toNodeGuarded reads next are these items rather than the template.
        parent::schema(array_map(
            fn (int $index): Component => $this->itemFor((string) $index, $rows[$index]),
            array_keys($rows),
        ));

        $this->slot('template', [$this->itemFor(self::INDEX_WILDCARD, [])]);

        $props = parent::resolveProps();

        $this->guardBounds($props);

        $props['addActionLabel'] ??= $this->chrome('forms.repeater_add');
        $props['translations'] = $this->itemChrome($props);

        return $props;
    }

    /**
     * One item: the declared schema cloned, every field inside it renamed to
     * this item's path, and each field handed its own slice of the row.
     *
     * @param  array<string, mixed>  $row
     */
    private function itemFor(string $index, array $row): RepeaterItem
    {
        $prefix = ($this->fieldName() ?? '').'.'.$index.'.';

        $components = array_map(static fn (Component $component): Component => clone $component, $this->itemSchema);

        foreach ($components as $component) {
            foreach ($component->subtreeComponents() as $descendant) {
                if (! $descendant instanceof Field) {
                    continue;
                }

                $name = $descendant->propValue('name');

                if (! is_string($name) || $name === '') {
                    continue;
                }

                if (str_contains($name, '.')) {
                    throw new InvalidArgumentException('A field inside a Repeater item needs a plain name; ['.$name.'] carries a path segment, and the repeater is what supplies the path.');
                }

                $descendant->name($prefix.$name);

                if (array_key_exists($name, $row)) {
                    $descendant->fillDefault($row[$name]);
                }
            }
        }

        $item = RepeaterItem::make()->schema($components);

        $label = $this->evaluate($this->itemLabel, [
            'state' => $row,
            'index' => $index === self::INDEX_WILDCARD ? null : (int) $index,
        ]);

        return is_string($label) && $label !== '' ? $item->label($label) : $item;
    }

    /**
     * Bounds that contradict each other are author misuse, so they fail at
     * serialization rather than rendering a control the reader cannot satisfy.
     * Checked against the RESOLVED props, since either bound may be a closure.
     *
     * @param  array<string, mixed>  $props
     */
    private function guardBounds(array $props): void
    {
        $min = is_int($props['minItems'] ?? null) ? $props['minItems'] : null;
        $max = is_int($props['maxItems'] ?? null) ? $props['maxItems'] : null;

        if ($min !== null && $max !== null && $max < $min) {
            throw new InvalidArgumentException('maxItems('.$max.') is below minItems('.$min.'), so no number of items would satisfy both.');
        }

        if ($max !== null && $this->itemState === null && $this->defaultItems > $max) {
            throw new InvalidArgumentException('defaultItems('.$this->defaultItems.') is above maxItems('.$max.'), so the field would render over its own limit.');
        }

        if ($min !== null && $this->itemState === null && $this->defaultItems < $min) {
            throw new InvalidArgumentException('defaultItems('.$this->defaultItems.') is below minItems('.$min.'), so the field would render under its own limit.');
        }
    }

    /**
     * The setterless item chrome (ADR-0014 D3). Only the controls that exist are
     * described: a bag naming a reorder handle on a field that cannot reorder
     * would be a translation nobody can reach.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, string>
     */
    private function itemChrome(array $props): array
    {
        // Unconditional, unlike the four below. Both are reachable on every
        // repeater regardless of which chrome the author turned on: any item can
        // end up without a resolved label, and any item can be removed after
        // failing validation (ADR-0043 amendment).
        $chrome = [
            'remove' => $this->chrome('forms.repeater_remove'),
            'add_first' => $this->chrome('forms.repeater_add_first'),
            'item_position' => $this->chrome('forms.repeater_item_position'),
            'removed_item' => $this->chrome('forms.repeater_removed_item'),
        ];

        if (($props['reorderable'] ?? false) === true) {
            $chrome['reorder'] = $this->chrome('forms.repeater_reorder');
        }

        if (($props['cloneable'] ?? false) === true) {
            $chrome['clone'] = $this->chrome('forms.repeater_clone');
        }

        if (($props['collapsible'] ?? false) === true) {
            $chrome['collapse'] = $this->chrome('forms.repeater_collapse');
            $chrome['expand'] = $this->chrome('forms.repeater_expand');
        }

        return $chrome;
    }

    private function fieldName(): ?string
    {
        $name = $this->propValue('name');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
