<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * The author-supplied attribute bag (ADR-0085), and the machinery only: a
 * surface exposes it by declaring its own public setter over these two methods,
 * so the capability exists exactly where an adapter draws it and nowhere else.
 *
 * RAW by election (ADR-0083 D1). Names and values reach the DOM verbatim and
 * nothing here filters either, because the sink is the attribute NAME and no
 * escaping touches names. This is the fifth outbound sink in
 * `docs/security-audit.md`, which carries the trust statement the channel
 * needs: a bag whose VALUES are computed from state is ordinary, and a bag
 * whose KEYS are is an XSS the framework cannot see.
 *
 * The one check below is a SHAPE guard rather than a belt, and the distinction
 * is the whole point of the election. It refuses a key that cannot become an
 * attribute name under any reading — `extraAttributes(['data-flag'])`, the list
 * an author writes when they meant a map — and refuses nothing for being
 * dangerous. A dangerous name is the channel working as elected.
 *
 * Bags are kept per SLOT because one component can own more than one element an
 * author reaches: a modal has a window and an overlay, and merging them would
 * put a window's attributes on the overlay.
 */
trait HasExtraAttributes
{
    /** @var array<string, list<array<string, mixed>|Closure>> */
    private array $extraAttributeBags = [];

    /**
     * v5's merge semantics exactly (`support/src/Concerns/HasExtraAttributes.php:19`
     * at v5.8.2): the default REPLACES everything set before it, and `merge: true`
     * appends a layer whose keys win over the layers beneath.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    protected function pushExtraAttributes(string $slot, array|Closure $attributes, bool $merge): static
    {
        if (is_array($attributes)) {
            self::assertAttributeNames($attributes);
        }

        if (! $merge) {
            $this->extraAttributeBags[$slot] = [$attributes];

            return $this;
        }

        $this->extraAttributeBags[$slot][] = $attributes;

        return $this;
    }

    /**
     * The slot's bag, layers folded in declaration order. Empty when the author
     * set none, which is what keeps the prop off the wire entirely under
     * ADR-0002 canonical form.
     *
     * @return array<string, mixed>
     */
    protected function resolvedExtraAttributes(string $slot): array
    {
        $bag = [];

        foreach ($this->extraAttributeBags[$slot] ?? [] as $layer) {
            $resolved = $this->evaluate($layer, $this->evaluationBag());

            if (! is_array($resolved)) {
                throw new InvalidArgumentException(sprintf(
                    'An extra attributes closure must return an array of attributes, and this one returned %s.',
                    get_debug_type($resolved),
                ));
            }

            self::assertAttributeNames($resolved);

            $bag = [...$bag, ...$resolved];
        }

        return $bag;
    }

    /**
     * Whether a slot was DECLARED, which is not the same as resolving non-empty:
     * a bag set on a surface that cannot draw one is author error even when the
     * closure it holds would resolve to nothing. The guards that refuse an inert
     * capability ask this rather than asking the resolved bag.
     */
    protected function hasExtraAttributeSlot(string $slot): bool
    {
        return ($this->extraAttributeBags[$slot] ?? []) !== [];
    }

    /**
     * @param  array<mixed>  $attributes
     */
    private static function assertAttributeNames(array $attributes): void
    {
        foreach (array_keys($attributes) as $name) {
            if (is_string($name) && $name !== '') {
                continue;
            }

            throw new InvalidArgumentException(sprintf(
                'An extra attribute name must be a non-empty string, and this bag carries %s. A bare list such as [\'data-flag\'] is the usual cause; write [\'data-flag\' => true].',
                is_string($name) ? 'an empty one' : get_debug_type($name),
            ));
        }
    }
}
