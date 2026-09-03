<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Contracts;

use Oriel\Oriel\Schema\Component;

/**
 * A field that owns every form value beneath it (ADR-0043).
 *
 * Marks the two fields whose own key holds a whole ordered array while their
 * expanded items carry names like `items.0.title` or `content.0.data.text`. The
 * renderer has the same concept as a registry flag (`ownsSubtreeState`), which
 * is what stops the form collecting those names as flat keys; this is the PHP
 * side of the same fact, and it exists so the nesting guard can ask "does this
 * descendant own state below itself" instead of naming classes one at a time.
 *
 * Nesting two of them is refused in v1 whichever way round they sit: a reorder
 * inside a reorder and the two-level Precognition pattern are untested, and the
 * routing snapshot is per level.
 *
 * The interface gained a member in ADR-0065. It had been a pure marker, and the
 * ADR-0048 first-render seed is what forced it to speak: the seed reads each
 * field's literal `default` prop, and a field that owns state below itself never
 * carries one, so the values it holds were invisible on a first render and a
 * per-row condition resolved against nothing.
 */
interface OwnsSubtreeState
{
    /**
     * This field's own state, flattened to the dotted paths a condition inside it
     * would read (ADR-0065 D4).
     *
     * Flat and dotted rather than nested, matching FormState exactly: the client
     * holds `fields["items.0.title"]` as a literal top-level key, so the seed
     * speaks the same shape the posted state does and one `$get('kind')` inside an
     * item resolves identically whether it is a first render or the fifth round
     * trip.
     *
     * @return array<string, mixed>
     */
    public function subtreeSeed(): array;

    /**
     * One item of this field's subtree, cloned from its declared schema and
     * bound to the given row, with every field inside renamed to the item's
     * absolute path (`items.2.title`) exactly as serialization binds it
     * (ADR-0073). `Repeater::INDEX_WILDCARD` as the index yields the template
     * under wildcard names (`items.*.title`), which is what the row-independent
     * attribute and message maps are keyed by.
     *
     * The validation walk asks for this instead of reading the item template,
     * because a per-row condition (`visible(fn (Get $get) => $get('kind') ===
     * 'hours')`) resolves RELATIVE to the row it is evaluated in (ADR-0048 D4), so
     * only a clone bound to that row's path can answer it for that row.
     */
    public function itemSchemaFor(string $index, mixed $row): Component;

    /**
     * Rules every item carries beside its fields' own, keyed relative to the
     * item (ADR-0073). A Repeater has none. A Builder has its discriminator:
     * `type` is required and must name a declared block, which is stricter than
     * v5's `required` alone and is the ADR-0033 D2 posture (a value must be one
     * the author declared) applied to a block type.
     *
     * @return array<string, list<mixed>>
     */
    public function itemRules(): array;
}
