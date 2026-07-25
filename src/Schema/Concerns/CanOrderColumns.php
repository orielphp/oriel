<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * The grid item order concern (ADR-0032 F2), carried by the Component base so
 * any component may declare where it sits in its container's visual order,
 * Filament's shape (which keeps columnOrder() in its own CanOrderColumns trait
 * rather than beside columnSpan()).
 *
 * Unlike a span or a start, an order is meaningful in a flex container as well
 * as a grid one, because the CSS `order` property applies to any flex or grid
 * item. The renderer therefore emits order classes in both contexts, and only
 * columnSpan and columnStart stay grid-only.
 *
 * A bare value applies from lg upward with no implicit base, since CSS `order`
 * already defaults to 0. A Closure resolves at serialization (ADR-0017), with
 * the guard and the canonical minimisation re-running against the resolved
 * value; a null resolution omits the prop.
 */
trait CanOrderColumns
{
    /**
     * @param  int|string|array<string, int|string|null>|Closure  $order
     */
    public function columnOrder(int|string|array|Closure $order): static
    {
        if (! $order instanceof Closure) {
            return $this->prop('columnOrder', GridVocabulary::normalizeOrder($order));
        }

        /** @return int|string|array<string, int|string>|null */
        $resolveOrder = function () use ($order): int|string|array|null {
            $resolved = $this->evaluate($order);

            if ($resolved === null) {
                return null;
            }

            if (! is_int($resolved) && ! is_string($resolved) && ! is_array($resolved)) {
                throw new InvalidArgumentException('A columnOrder closure must resolve to an integer, a string, a breakpoint array, or null.');
            }

            return GridVocabulary::normalizeOrder($resolved);
        };

        return $this->propUnlessResolved('columnOrder', $resolveOrder, null);
    }
}
