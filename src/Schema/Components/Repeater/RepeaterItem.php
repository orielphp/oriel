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
 * it takes no item state and carries no setters beyond its label.
 */
final class RepeaterItem extends Component
{
    use HasLabel;

    protected function type(): string
    {
        return 'repeater-item';
    }
}
