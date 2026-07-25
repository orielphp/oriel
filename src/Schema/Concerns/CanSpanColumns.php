<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * The grid item span concern (ADR-0028), carried by the Component base so any
 * component placed inside a grid-context parent may span columns, Filament's
 * shape. Outside a grid context the renderer's col-span classes are CSS-inert,
 * so a span is ignored there by construction. A bare value applies from lg
 * upward over an implicit span of 1 below; "full" spans every column. A
 * Closure resolves at serialization (ADR-0017), with the guard and the
 * canonical minimisation re-running against the resolved value.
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

        // The wrapper defers the guard and minimisation until the authored
        // closure resolves; a null resolution normalises to the implicit span
        // of 1, which the re-run omission check then drops from the wire.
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
     * The grid line the item starts on (ADR-0032 F2). Lives here rather than in
     * its own concern because Filament declares columnStart() in this same
     * CanSpanColumns trait; columnOrder() is the sibling concern it keeps
     * separate. Grid-only: `grid-column-start` has no meaning on an element
     * that is not a grid item, so a start outside a grid context is ignored,
     * documented behavior rather than an error.
     *
     * @param  int|string|array<string, int|string|null>|Closure  $start
     */
    public function columnStart(int|string|array|Closure $start): static
    {
        if (! $start instanceof Closure) {
            return $this->prop('columnStart', GridVocabulary::normalizeStart($start));
        }

        // A start has no implicit base, so a null resolution means "unset" and
        // the omission check in resolveProps() drops it from the wire entirely.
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
}
