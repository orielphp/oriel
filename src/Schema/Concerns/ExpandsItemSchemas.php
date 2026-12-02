<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;

/**
 * The machinery shared by every field that expands one declared subtree once per item. A Builder
 * is a Repeater whose items are typed: the same clone of a declared schema, the same rename of
 * every field to its item's path, the same routing of each field's slice of the row through its
 * own fillDefault(), the same nesting refusal and the same setterless chrome bag.
 *
 * Only the prefix varies: a repeater item's fields sit at `items.0.title`, a builder block's one
 * segment deeper at `content.0.data.text`, because a block's fields nest under `data` beside the
 * `type` discriminator.
 */
trait ExpandsItemSchemas
{
    /**
     * Refuses a descendant that owns state below itself, when the schema is declared, so the stack
     * trace names the offending call. Asks the capability rather than the class, so a Repeater
     * inside a Builder and the reverse are refused by the same line as either inside itself: a
     * reorder inside a reorder, a two-level Precognition pattern, and a routing snapshot that
     * knows one level are all untested.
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
     * Renames every field in one cloned item subtree under $prefix and hands each its own slice of
     * $row. The fill goes through the field's own fillDefault(), which is why items are cloned
     * components rather than copied nodes: only a FileUpload knows a stored path becomes a
     * retained token, and only a Checkbox knows a bool becomes an int.
     *
     * @param  array<Component>  $components
     * @param  array<string, mixed>  $row
     * @param  Model|null  $record  The related record the row is, which an upload's retained token names.
     */
    protected function bindItemFields(array $components, string $prefix, array $row, ?Model $record = null): void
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
                    if ($descendant instanceof FileUpload) {
                        $descendant->retainedFor($record);
                    }

                    $descendant->fillDefault($row[$name]);
                }
            }
        }
    }

    /**
     * Seeds one row's fields at $prefix, one level deep and no deeper. A row's keys are field
     * names, and a field's value may itself be an array (a KeyValue map, a TagsInput list);
     * descending would seed `tags.0.0` and hand `$get('tags')` a fragment instead of the list.
     *
     * The two owners call this rather than inherit one seed because what sits above differs: a
     * repeater's fields are the row, a builder's sit under `data` beside the `type` discriminator.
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
     * Deep-clones a declared subtree so each item can be renamed without touching the template.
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
     * The setterless item chrome, keyed off this field's translation prefix. Only controls that
     * exist are described, since a bag naming a reorder handle on a field that cannot reorder
     * would be a translation nobody reaches. The first four are unconditional because every such
     * field can have an item without a resolved heading, and any item can be removed after failing
     * validation.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, string>
     */
    protected function itemChrome(string $prefix, array $props): array
    {
        $chrome = [
            // A header-less item draws no remove control either.
            ...(($props['deletable'] ?? true) !== false && ($props['itemHeaders'] ?? true) !== false
                ? ['remove' => $this->chrome("forms.{$prefix}_remove")]
                : []),
            'add_first' => $this->chrome("forms.{$prefix}_add_first"),
            'item_position' => $this->chrome("forms.{$prefix}_item_position"),
            'removed_item' => $this->chrome("forms.{$prefix}_removed_item"),
        ];

        // The grip's word goes with the grip; the buttons carry their own.
        if (($props['reorderable'] ?? true) !== false && ($props['reorderableWithDragAndDrop'] ?? true) !== false) {
            $chrome['reorder'] = $this->chrome("forms.{$prefix}_reorder");
        }

        if (($props['reorderableWithButtons'] ?? false) === true) {
            $chrome['move_up'] = $this->chrome("forms.{$prefix}_move_up");
            $chrome['move_down'] = $this->chrome("forms.{$prefix}_move_down");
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
     * Contradictory bounds are author misuse and fail at serialization rather than render a
     * control the reader cannot satisfy. A bound a closure decides is followed instead, and
     * validation holds it.
     *
     * Only min against max is shared. The Repeater's other two checks concern `defaultItems()`,
     * which a Builder lacks: a Builder starts with no blocks, since no answer says which type a
     * default block would be.
     *
     * @param  array<string, mixed>  $props
     */
    protected function guardBounds(array $props): void
    {
        $min = is_int($props['minItems'] ?? null) ? $props['minItems'] : null;
        $max = is_int($props['maxItems'] ?? null) ? $props['maxItems'] : null;

        if ($min !== null && $max !== null && $max < $min && ! $this->countIsDecidedLater('minItems', 'maxItems')) {
            throw new InvalidArgumentException('maxItems('.$max.') is below minItems('.$min.'), so no number of items would satisfy both.');
        }
    }

    /** The name this field goes by in its own guard messages. */
    private function itemOwnerName(): string
    {
        return class_basename(static::class);
    }
}
