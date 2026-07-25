<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Support\FlexVocabulary;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * A flexbox row (ADR-0032 F1), mirroring the verified Filament v5
 * Flex::make(array $schema)->from($breakpoint) with per-child ->grow(bool).
 *
 * The row is horizontal at every width by default; from() names the breakpoint
 * it becomes horizontal at, stacking below it, which is Filament's semantics
 * for the same method. The breakpoint comes from the ADR-0028 vocabulary and
 * the same construction guard, so the renderer's literal class tables stay
 * provably complete.
 *
 * A flex child is not a grid item, so columnSpan() and columnStart() are
 * ignored inside a Flex (ADR-0028 L2's documented inertness). columnOrder() is
 * not: the CSS order property applies to flex items too, so it works here.
 */
final class Flex extends Component
{
    /**
     * The default is empty only to stay compatible with the base make()
     * signature, the same accommodation ActionGroup makes; a row with nothing
     * in it is author misuse and fails fast.
     *
     * @param  array<Component>  $schema
     */
    public static function make(array $schema = []): static
    {
        if ($schema === []) {
            throw new InvalidArgumentException('A flex row needs at least one child; pass its components to Flex::make().');
        }

        $flex = self::instantiate();
        $flex->schema($schema);
        $flex->configure();

        return $flex;
    }

    /**
     * The breakpoint the row becomes horizontal at, stacking below it. Omitted
     * from the wire when it means "horizontal everywhere", which is both the
     * unset default and what the "default" breakpoint spells.
     */
    public function from(string|Closure $breakpoint): static
    {
        return $this->boundedProp(
            'from',
            $breakpoint,
            GridVocabulary::normalizeFromBreakpoint(...),
            default: null,
        );
    }

    /**
     * Main-axis distribution, Filament's align(). "start" is the CSS default
     * and so is omitted per canonical form.
     */
    public function align(string|Closure $alignment): static
    {
        return $this->boundedProp(
            'align',
            $alignment,
            FlexVocabulary::normalizeAlignment(...),
            default: 'start',
        );
    }

    /**
     * Cross-axis alignment, Filament's verticalAlignment(). "start" is Oriel's
     * wire default (ADR-0032 F1: panels of unequal height reading top-aligned
     * is the useful default, and it is what Filament's own from-breakpoint rule
     * applies), so it is omitted.
     */
    public function verticalAlignment(string|Closure $alignment): static
    {
        return $this->boundedProp(
            'verticalAlignment',
            $alignment,
            FlexVocabulary::normalizeVerticalAlignment(...),
            default: 'start',
        );
    }

    /**
     * The one deferral path the three bounded string props share: a literal
     * value is guarded and compared to its wire default now, a Closure is
     * stored and guarded once it resolves (ADR-0017), with a null resolution
     * folding onto the default so the omission check drops it.
     *
     * @param  Closure(string): ?string  $normalize
     */
    private function boundedProp(string $name, string|Closure $value, Closure $normalize, ?string $default): static
    {
        if (! $value instanceof Closure) {
            return $this->propUnless($name, $normalize($value), $default);
        }

        /** @return string|null */
        $resolve = function () use ($value, $normalize, $name, $default): ?string {
            $resolved = $this->evaluate($value);

            if ($resolved === null) {
                return $default;
            }

            if (! is_string($resolved)) {
                throw new InvalidArgumentException(sprintf('A %s() closure must resolve to a string or null.', $name));
            }

            return $normalize($resolved);
        };

        return $this->propUnlessResolved($name, $resolve, $default);
    }

    protected function type(): string
    {
        return 'flex';
    }
}
