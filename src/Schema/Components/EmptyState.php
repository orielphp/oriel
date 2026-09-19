<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeCompact;
use Oriel\Oriel\Schema\Concerns\CanBeContained;
use Oriel\Oriel\Schema\Concerns\HasContainerIcon;

/**
 * A centred "there is nothing here" block, usable anywhere in a schema
 * (ADR-0086): v5's EmptyState, and the container chrome's second consumer.
 *
 * Its whole trait set is a SUBSET of Section's, counted at v5.8.2 (`7f52d19`):
 * the icon family, `compact()` and `contained()` are all shared, and what it
 * adds is a required heading and a footer. That is why the chrome shipped
 * first and this is a node declaration plus a component.
 *
 * THE HEADING IS REQUIRED, which is v5's shape rather than a choice: its
 * constructor takes one and there is no setter path that reaches a headingless
 * empty state. An empty state whose only content is an icon would say nothing
 * at all to a screen reader.
 *
 * It is required at CONSTRUCTION rather than in the signature, because the
 * base `Component::make()` declares no parameters and PHP refuses a subclass
 * that adds a mandatory one. So the argument is optional to the type system
 * and mandatory to the builder, which is the shape ADR-0016 already asks for:
 * validate invariants at construction, loudly.
 *
 * THIS IS NOT THE TABLE'S EMPTY STATE, and the two stay separate deliberately.
 * A table's is chrome ON the table (`Table\Concerns\HasEmptyState`), reached
 * through `emptyStateHeading()` and its siblings, and it knows things this node
 * cannot — whether the table is FILTERED, and how to offer a reset. This one is
 * an ordinary schema node an author places. v5 keeps the same split.
 */
final class EmptyState extends Component
{
    use CanBeCompact;
    use CanBeContained;
    use HasContainerIcon;

    public static function make(?string $heading = null): static
    {
        if ($heading === null) {
            throw new InvalidArgumentException('An empty state needs a heading: it is the only thing a screen reader has to go on, and its icon is decorative.');
        }

        $emptyState = self::instantiate();

        $emptyState->heading($heading);
        $emptyState->configure();

        return $emptyState;
    }

    public function heading(string|Closure $heading): static
    {
        return $this->prop('heading', $heading);
    }

    public function description(string|Closure $description): static
    {
        return $this->prop('description', $description);
    }

    /**
     * Content below the text, typically the action that fills the emptiness.
     *
     * @param  array<Component>  $components
     */
    public function footer(array $components): static
    {
        return $this->slot('footer', $components);
    }

    protected function type(): string
    {
        return 'empty-state';
    }
}
