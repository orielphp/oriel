<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Repeater;

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasLabel;

/**
 * One item of a Repeater, and the boundary the client needs (ADR-0043 N1).
 *
 * A repeater's expanded items are a flat run of field subtrees, and without a
 * container per item the renderer cannot tell where one item ends and the next
 * begins, which is the same reason it could not attach a drag handle, a delete
 * control, or a collapse state to anything. This is that container and nothing
 * else: it holds the item's fields and, when the author asked for one, the label
 * the Repeater resolved against that item's own state.
 *
 * It is deliberately its own type rather than a reused Stack. A Stack an author
 * wrote and an item boundary the Repeater generated mean different things to the
 * renderer, and a type that says which one it is cannot be confused for the
 * other.
 *
 * Not part of the authoring surface: only Repeater constructs one, which is why
 * it takes no item state and carries no setters beyond its label and, when the
 * repeater is relationship-backed, the key of the record it stands for.
 */
final class RepeaterItem extends Component
{
    use HasLabel;

    /**
     * The related record this item IS (ADR-0067 D1).
     *
     * Present only on a relationship-backed repeater's expanded items, which is
     * canonical minimisation doing real work here rather than saving bytes: its
     * ABSENCE is the create marker, so a plain repeater's items and a
     * relationship repeater's newly added rows say the same thing by carrying
     * nothing. The template item never carries one either, for the same reason —
     * every row instantiated from it is new.
     *
     * It rides BESIDE the index, never replacing it. The index remains what
     * every field name is built from and what a validation error routes
     * through (ADR-0043 N2); this is what a row MEANS, not where it sits.
     */
    public function recordKey(string|int|float|bool $key): static
    {
        return $this->prop('recordKey', is_bool($key) ? (int) $key : $key);
    }

    protected function type(): string
    {
        return 'repeater-item';
    }
}
