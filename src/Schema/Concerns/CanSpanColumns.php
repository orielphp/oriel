<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * Grid item span, carried by the Component base so any component inside a grid-context parent may
 * span columns, as in v5. Outside a grid context the col-span classes are CSS-inert. A bare value
 * applies from lg upward over an implicit span of 1; "full" spans every column. A Closure resolves
 * at serialization, the guard and minimisation re-running on the result.
 */
trait CanSpanColumns
{
    /**
     * @param  int|string|array<string, int|string|null>|Closure  $span
     */
    public function columnSpan(int|string|array|Closure $span): static
    {
        if (! $span instanceof Closure) {
            return $this->propUnless('columnSpan', GridVocabulary::normalizeSpan($span), 1);
        }

        // A null resolution normalises to the implicit span of 1, which the omission check then
        // drops.
        /** @return int|string|array<string, int|string> */
        $resolveSpan = function () use ($span): int|string|array {
            $resolved = $this->evaluate($span);

            if ($resolved === null) {
                return 1;
            }

            if (! is_int($resolved) && ! is_string($resolved) && ! is_array($resolved)) {
                throw new InvalidArgumentException('A columnSpan closure must resolve to an integer, a string, a breakpoint array, or null.');
            }

            return GridVocabulary::normalizeSpan($resolved);
        };

        return $this->propUnlessResolved('columnSpan', $resolveSpan, 1);
    }

    public function columnSpanFull(): static
    {
        return $this->columnSpan(['default' => 'full']);
    }

    /**
     * The grid line the item starts on. It lives here because v5 declares columnStart() in this
     * same trait. Grid-only: `grid-column-start` means nothing outside a grid item, so a start
     * there is ignored.
     *
     * @param  int|string|array<string, int|string|null>|Closure  $start
     */
    public function columnStart(int|string|array|Closure $start): static
    {
        if (! $start instanceof Closure) {
            return $this->prop('columnStart', GridVocabulary::normalizeStart($start));
        }

        // A start has no implicit base, so a null resolution means unset and the omission check
        // drops it.
        /** @return int|string|array<string, int|string>|null */
        $resolveStart = function () use ($start): int|string|array|null {
            $resolved = $this->evaluate($start);

            if ($resolved === null) {
                return null;
            }

            if (! is_int($resolved) && ! is_string($resolved) && ! is_array($resolved)) {
                throw new InvalidArgumentException('A columnStart closure must resolve to an integer, a string, a breakpoint array, or null.');
            }

            return GridVocabulary::normalizeStart($resolved);
        };

        return $this->propUnlessResolved('columnStart', $resolveStart, null);
    }

    /**
     * A placeholder takes the grid place of the component it stands for.
     *
     * @internal
     */
    public function spanLike(Component $other): static
    {
        foreach (['columnSpan', 'columnStart'] as $key) {
            if (array_key_exists($key, $other->props)) {
                $this->props[$key] = $other->props[$key];
            }

            if (array_key_exists($key, $other->propDefaults)) {
                $this->propDefaults[$key] = $other->propDefaults[$key];
            }
        }

        return $this;
    }
}
