<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * v5's `CanBeHiddenResponsively`, carried by a table column and a layout container alike: the
 * reader's screen takes the node off. `hiddenFrom('md')` hides it once the screen is at least that
 * wide and `visibleFrom('md')` hides it until the screen is.
 *
 * A different thing from `hidden()`, which is the author saying the table has no such column on
 * this request, and from the column manager's toggle, which is the reader's own choice. This is
 * neither: it is the reader's viewport, which the server never sees, so it never gates the sort or
 * search whitelists, the summaries or an export, all of which read the column whether or not this
 * screen draws it.
 *
 * Two deliberate departures from v5. A breakpoint outside `sm`, `md`, `lg`, `xl` and `2xl` is
 * refused where v5 accepts any string and writes a class no stylesheet has a rule for, so the
 * column simply never hides. And the `hasDynamicHiddenFrom()` and `hasDynamicVisibleFrom()`
 * methods are not carried: they exist only to defeat v5's per-column attribute HTML cache, which
 * Oriel has no counterpart of.
 */
trait CanBeHiddenResponsively
{
    /** The five breakpoints v5's stylesheet has a rule for, which are Tailwind's defaults. */
    private const array HIDING_BREAKPOINTS = ['sm', 'md', 'lg', 'xl', '2xl'];

    protected string|Closure|null $hiddenFrom = null;

    protected string|Closure|null $visibleFrom = null;

    public function hiddenFrom(string|Closure|null $breakpoint): static
    {
        $this->hiddenFrom = is_string($breakpoint) ? self::assertHidingBreakpoint($breakpoint, 'hiddenFrom') : $breakpoint;

        return $this;
    }

    public function visibleFrom(string|Closure|null $breakpoint): static
    {
        $this->visibleFrom = is_string($breakpoint) ? self::assertHidingBreakpoint($breakpoint, 'visibleFrom') : $breakpoint;

        return $this;
    }

    public function getHiddenFrom(): ?string
    {
        return $this->resolveHidingBreakpoint($this->hiddenFrom, 'hiddenFrom');
    }

    public function getVisibleFrom(): ?string
    {
        return $this->resolveHidingBreakpoint($this->visibleFrom, 'visibleFrom');
    }

    /**
     * The wire keys, each omitted when unset.
     *
     * @return array<string, string>
     */
    protected function responsiveProps(): array
    {
        return array_filter([
            'hiddenFrom' => $this->getHiddenFrom(),
            'visibleFrom' => $this->getVisibleFrom(),
        ], static fn (?string $breakpoint): bool => $breakpoint !== null);
    }

    /**
     * Applied at the call for a literal, where failing fast is the better signal, and at
     * serialization for what a Closure resolved to.
     */
    private function resolveHidingBreakpoint(string|Closure|null $breakpoint, string $method): ?string
    {
        $resolved = $this->evaluate($breakpoint);

        if ($resolved === null) {
            return null;
        }

        return is_string($resolved)
            ? self::assertHidingBreakpoint($resolved, $method)
            : throw new InvalidArgumentException(sprintf('%s() resolved to %s, but a breakpoint is a string: one of %s.', $method, get_debug_type($resolved), implode(', ', self::HIDING_BREAKPOINTS)));
    }

    private static function assertHidingBreakpoint(string $breakpoint, string $method): string
    {
        if (! in_array($breakpoint, self::HIDING_BREAKPOINTS, true)) {
            throw new InvalidArgumentException(sprintf(
                '%s() takes one of %s, "%s" given. v5 accepts any string and a value outside these five has no rule behind it, so it would hide nothing.',
                $method,
                implode(', ', self::HIDING_BREAKPOINTS),
                $breakpoint,
            ));
        }

        return $breakpoint;
    }
}
