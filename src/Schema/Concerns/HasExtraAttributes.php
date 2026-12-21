<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\ClosureDemand;

/**
 * The author-supplied attribute bag, machinery only: a surface exposes it by declaring its own
 * public setter over these methods, so the capability exists exactly where an adapter draws it.
 *
 * Raw by design: names and values reach the DOM verbatim and nothing filters either, since the
 * sink is the attribute name and no escaping touches names. `docs/security-audit.md` carries the
 * trust statement: a bag whose values are computed from state is ordinary, and one whose keys are
 * is an XSS the framework cannot see.
 *
 * The one check is a shape guard, not a safety belt: it refuses a key that cannot become an
 * attribute name at all (`extraAttributes(['data-flag'])`, a list where a map was meant), and
 * nothing for being dangerous.
 *
 * Bags are kept per slot because one component can own several elements an author reaches: a
 * modal's window and overlay must not share attributes.
 */
trait HasExtraAttributes
{
    /**
     * Keys the renderer's framework reads as props and not as attributes, so no HTML attribute can
     * be meant by them.
     */
    private const array FRAMEWORK_KEYS = ['ref', 'key', 'ref_for', 'ref_key', 'innerHTML', 'textContent', 'outerHTML', 'className', 'modelValue'];

    /** @var array<string, list<array<string, mixed>|Closure>> */
    private array $extraAttributeBags = [];

    /** @var array<string, bool> */
    private array $recordReadingSlots = [];

    /**
     * The default replaces everything set before it, and `merge: true` appends a layer whose keys
     * win over the layers beneath, as in v5.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    protected function pushExtraAttributes(string $slot, array|Closure $attributes, bool $merge): static
    {
        unset($this->recordReadingSlots[$slot]);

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
     * Every layer of every slot, for the walks that read closure signatures.
     *
     * @return list<mixed>
     */
    protected function extraAttributeLayers(): array
    {
        return array_merge(...array_values($this->extraAttributeBags ?: [[]]));
    }

    /**
     * The slot's bag, layers folded in declaration order. Empty when the author set none, which
     * keeps the prop off the wire.
     *
     * @param  array<string, mixed>  $injections  what a per-record resolution hands its closures
     * @return array<string, mixed>
     */
    protected function resolvedExtraAttributes(string $slot, array $injections = []): array
    {
        $bag = [];

        foreach ($this->extraAttributeBags[$slot] ?? [] as $layer) {
            $resolved = $this->evaluate($layer, [...$this->evaluationBag(), ...$injections]);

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
     * Whether a closure in this slot asks for the record or the state, so the bag has to resolve
     * once per row. A slot that does rides each row's cell and carries nothing at the column.
     */
    protected function extraAttributesReadRecord(string $slot): bool
    {
        return $this->recordReadingSlots[$slot] ??= array_any(
            $this->extraAttributeBags[$slot] ?? [],
            static fn (mixed $layer): bool => $layer instanceof Closure
                && (ClosureDemand::of($layer)->recordParameter() ?? ClosureDemand::of($layer)->stateParameter()) !== null,
        );
    }

    /**
     * Refuses a closure in this slot that asks for the record. A bag that resolves once per
     * serialization has no record to hand it, and a loud refusal beats a signature that happens to
     * resolve to null.
     */
    protected function refuseRecordReadingBag(string $slot, string $surface): void
    {
        foreach ($this->extraAttributeBags[$slot] ?? [] as $layer) {
            if (! $layer instanceof Closure) {
                continue;
            }

            $parameter = ClosureDemand::of($layer)->recordParameter();

            if ($parameter !== null) {
                throw new InvalidArgumentException(sprintf('The %s bag resolves once when the table serializes and cannot read a record, so its closure cannot ask for $%s. Pass an array, or a closure without a record.', $surface, $parameter));
            }
        }
    }

    /**
     * Whether a slot was declared, which is not the same as resolving non-empty: a bag on a
     * surface that cannot draw one is author error even when its closure resolves to nothing. The
     * guards refusing an inert capability ask this.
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
            if (! is_string($name) || $name === '') {
                throw new InvalidArgumentException(sprintf(
                    'An extra attribute name must be a non-empty string, and this bag carries %s. A bare list such as [\'data-flag\'] is the usual cause; write [\'data-flag\' => true].',
                    is_string($name) ? 'an empty one' : get_debug_type($name),
                ));
            }

            if (preg_match('/[\s"\'>\/=\x00-\x1f\x7f]/', $name) === 1) {
                throw new InvalidArgumentException(sprintf('"%s" cannot be an HTML attribute name: a name carrying whitespace or one of " \' > / = makes the browser refuse to draw the element.', $name));
            }

            if (in_array($name, self::FRAMEWORK_KEYS, true) || str_starts_with($name, 'onVnode') || preg_match('/^__/', $name) === 1) {
                throw new InvalidArgumentException(sprintf('"%s" is not an attribute: the renderer reads it as a framework prop, where it would replace a template ref, a key, or the element\'s own content. Write an attribute, or change the content on the server.', $name));
            }
        }
    }
}
