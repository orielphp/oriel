<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;

/**
 * The machinery shared by every field that expands one declared subtree once
 * per item (ADR-0043 B1).
 *
 * Extracted when the Builder arrived, because a Builder is a Repeater whose
 * items are TYPED and nothing else about the mechanism differs: the same clone
 * of a declared schema, the same rename of every field inside it to that item's
 * path, the same routing of each field's own slice of the row through the
 * field's own fillDefault(), the same refusal to nest, and the same setterless
 * chrome bag. Two copies of that would be two places for the next routing defect
 * to live.
 *
 * The one thing that varies is the PREFIX. A repeater item's fields sit at
 * `items.0.title`; a builder block's sit one segment deeper at
 * `content.0.data.text`, because v5 nests a block's fields under `data` beside
 * the `type` discriminator. Passing the prefix in is the whole of the
 * difference, which is why this generalised rather than forked.
 */
trait ExpandsItemSchemas
{
    /**
     * Refuses a descendant that owns state below itself, at the moment the
     * schema is declared rather than at serialization, so the stack trace names
     * the offending call.
     *
     * Asks the CAPABILITY rather than the class, so a Repeater inside a Builder
     * and a Builder inside a Repeater are refused by the same line that refuses
     * either inside itself. Every one of those four is the same untested thing:
     * a reorder inside a reorder, a two-level Precognition pattern, and a
     * routing snapshot that only knows about one level.
     *
     * @param  array<Component>  $components
     */
    protected function guardNoNestedSubtreeState(array $components): void
    {
        foreach ($components as $component) {
            foreach ($component->subtreeComponents() as $descendant) {
                if ($descendant instanceof OwnsSubtreeState) {
                    throw new InvalidArgumentException(sprintf(
                        'A %s cannot nest a %s in v1: index-stable error routing across two levels is unverified, so it is refused rather than guessed at.',
                        $this->itemOwnerName(),
                        class_basename($descendant),
                    ));
                }
            }
        }
    }

    /**
     * Renames every field in one cloned item subtree to sit under $prefix, and
     * hands each field its own slice of $row.
     *
     * The fill goes through the field's OWN fillDefault() rather than being
     * written onto a node here, which is the whole reason items are cloned
     * components and not copied nodes: only a FileUpload knows a stored path has
     * to become a retained token, and only a Checkbox knows a bool becomes an
     * int.
     *
     * @param  array<Component>  $components
     * @param  array<string, mixed>  $row
     */
    protected function bindItemFields(array $components, string $prefix, array $row): void
    {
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
                    throw new InvalidArgumentException('A field inside a '.$this->itemOwnerName().' item needs a plain name; ['.$name.'] carries a path segment, and the '.$this->itemOwnerName().' is what supplies the path.');
                }

                $descendant->name($prefix.$name);

                if (array_key_exists($name, $row)) {
                    $descendant->fillDefault($row[$name]);
                }
            }
        }
    }

    /**
     * Seeds one row's fields at $prefix, ONE LEVEL DEEP and no deeper (ADR-0065 D4).
     *
     * The depth is the point. A row's keys are field names, and a field's value may
     * itself be an array: a KeyValue holds a map, a TagsInput and a CheckboxList
     * hold lists. Descending into those would seed `tags.0.0` and hand
     * `$get('tags')` a fragment instead of the list the field actually holds, so
     * the walk stops where the fields are.
     *
     * The two owners still differ in what sits above this, which is why they call
     * it rather than inherit one seed: a repeater's fields are the row, while a
     * builder's are one segment further down, under `data` beside the `type`
     * discriminator. That is the same prefix difference this trait was extracted
     * for.
     *
     * @param  array<string, mixed>  $seed
     * @param  array<array-key, mixed>  $row
     */
    protected static function seedRowFields(array &$seed, string $prefix, array $row): void
    {
        foreach ($row as $name => $value) {
            $seed[$prefix.$name] = $value;
        }
    }

    /**
     * Deep-clones a declared subtree so each item can be renamed without
     * touching the template every other item is derived from.
     *
     * @param  array<Component>  $components
     * @return list<Component>
     */
    protected function cloneItemSchema(array $components): array
    {
        return array_values(array_map(
            static fn (Component $component): Component => clone $component,
            $components,
        ));
    }

    /**
     * The setterless item chrome (ADR-0014 D3), keyed off this field's own
     * translation prefix. Only the controls that exist are described: a bag
     * naming a reorder handle on a field that cannot reorder would be a
     * translation nobody can reach.
     *
     * The first four are unconditional because all four are reachable on every
     * such field whatever chrome the author turned on: any item can end up
     * without a resolved heading, and any item can be removed after failing
     * validation (ADR-0043 amendment).
     *
     * @param  array<string, mixed>  $props
     * @return array<string, string>
     */
    protected function itemChrome(string $prefix, array $props): array
    {
        $chrome = [
            'remove' => $this->chrome("forms.{$prefix}_remove"),
            'add_first' => $this->chrome("forms.{$prefix}_add_first"),
            'item_position' => $this->chrome("forms.{$prefix}_item_position"),
            'removed_item' => $this->chrome("forms.{$prefix}_removed_item"),
        ];

        if (($props['reorderable'] ?? false) === true) {
            $chrome['reorder'] = $this->chrome("forms.{$prefix}_reorder");
        }

        if (($props['cloneable'] ?? false) === true) {
            $chrome['clone'] = $this->chrome("forms.{$prefix}_clone");
        }

        if (($props['collapsible'] ?? false) === true) {
            $chrome['collapse'] = $this->chrome("forms.{$prefix}_collapse");
            $chrome['expand'] = $this->chrome("forms.{$prefix}_expand");
        }

        return $chrome;
    }

    /**
     * Bounds that contradict each other are author misuse, so they fail at
     * serialization rather than rendering a control the reader cannot satisfy.
     * Checked against the RESOLVED props, since either bound may be a closure.
     *
     * Only the min-versus-max contradiction is shared. The Repeater's other two
     * checks are about `defaultItems()`, which is a Repeater setter and not a
     * Builder one: a Builder legitimately starts with no blocks, because there
     * is no answer to which type a default block would be, so "renders under its
     * own minimum" is the reader's job to fix there rather than the author's.
     *
     * @param  array<string, mixed>  $props
     */
    protected function guardBounds(array $props): void
    {
        $min = is_int($props['minItems'] ?? null) ? $props['minItems'] : null;
        $max = is_int($props['maxItems'] ?? null) ? $props['maxItems'] : null;

        if ($min !== null && $max !== null && $max < $min) {
            throw new InvalidArgumentException('maxItems('.$max.') is below minItems('.$min.'), so no number of items would satisfy both.');
        }
    }

    /** The name this field goes by in its own guard messages. */
    private function itemOwnerName(): string
    {
        return class_basename(static::class);
    }
}
