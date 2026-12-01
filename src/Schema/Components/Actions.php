<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;

/**
 * A Flex whose children take only the width they need, so alignment() has free space to
 * distribute, and that wraps onto a further line where they do not fit, as v5's `.fi-ac` row does.
 * It serializes as the `flex` node with `wrap: true` and `grow: false` on each child.
 * sticky(), verticalAlignment() and from() are the Flex ones.
 *
 * A child's own grow(false) or closure is kept. A literal grow(true) is the Flex default and
 * leaves no trace on the child, so the row cannot tell it from an unset one.
 */
final class Actions extends Flex
{
    private bool|Closure $fullWidth = false;

    /**
     * @param  array<Component>  $schema
     */
    #[\Override]
    public static function make(array $schema = []): static
    {
        if ($schema === []) {
            throw new InvalidArgumentException('An actions row needs at least one child; pass its actions to Actions::make().');
        }

        return parent::make($schema);
    }

    /**
     * Lets the children share the row, as they do in a plain Flex, instead of keeping their own
     * width. alignment() then has no free space to distribute.
     */
    public function fullWidth(bool|Closure $condition = true): static
    {
        $this->fullWidth = $condition;

        return $this;
    }

    /**
     * The default is set by a closure over this row rather than by a value, so a fullWidth() that
     * resolves differently next time, or is called after the children are set, still decides.
     */
    #[\Override]
    protected function resolveProps(): array
    {
        foreach ($this->componentChildren() as $child) {
            if (! $child->hasProp('grow')) {
                $child->grow(fn (): bool => (bool) $this->evaluate($this->fullWidth));
            }
        }

        // v5's full width row is the one that does not wrap.
        $this->propUnlessResolved('wrap', fn (): bool => ! $this->evaluate($this->fullWidth), false);

        return parent::resolveProps();
    }
}
