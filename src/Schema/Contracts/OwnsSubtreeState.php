<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Contracts;

use Oriel\Oriel\Schema\Component;

/**
 * A field that owns every form value beneath it: its own key holds a whole ordered array while its
 * expanded items carry names like `items.0.title` or `content.0.data.text`. The renderer's
 * registry flag `ownsSubtreeState` stops the form collecting those names as flat keys; this is the
 * PHP side, so the nesting guard can ask the capability instead of naming classes.
 *
 * Nesting two of them is refused whichever way round: a reorder inside a reorder and the two-level
 * Precognition pattern are untested, and the routing snapshot is per level.
 *
 * The first-render seed reads each field's literal `default` prop, which such a field never
 * carries, so it states its own state through subtreeSeed().
 */
interface OwnsSubtreeState
{
    /**
     * This field's own state, flattened to the dotted paths a condition inside it reads. Flat and
     * dotted as FormState is: the client holds `fields["items.0.title"]` as a literal top-level
     * key, so one `$get('kind')` inside an item resolves the same on a first render and on the
     * fifth round trip.
     *
     * @return array<string, mixed>
     */
    public function subtreeSeed(): array;

    /**
     * One item of this field's subtree, cloned from its declared schema and bound to the given
     * row, every field renamed to the item's absolute path (`items.2.title`) as serialization
     * binds it. `Repeater::INDEX_WILDCARD` as the index yields the template under wildcard names
     * (`items.*.title`), which keys the row-independent attribute and message maps.
     *
     * The validation walk asks for this rather than reading the template, because a per-row
     * condition resolves relative to its row, so only a clone bound to that row's path can answer
     * for it.
     */
    public function itemSchemaFor(string $index, mixed $row): Component;

    /**
     * Rules every item carries beside its fields' own, keyed relative to the item. A Repeater has
     * none. A Builder has its discriminator: `type` is required and must name a declared block,
     * stricter than v5's `required` alone, since a value must be one the author declared.
     *
     * @return array<string, list<mixed>>
     */
    public function itemRules(): array;

    /** The item cap for this request, a closure's evaluated; null when undeclared. */
    public function getMaxItems(): ?int;
}
