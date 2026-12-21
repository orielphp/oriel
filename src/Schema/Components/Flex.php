<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\EntanglesStateWithSingularRelationship;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;
use Oriel\Oriel\Schema\Contracts\DefersLoading;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Support\FlexVocabulary;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * Horizontal everywhere by default; from() names the breakpoint it becomes horizontal at.
 * columnSpan() and columnStart() do not apply to flex children; columnOrder() does.
 *
 * Not final: {@see Actions} is this row with its children's growth defaulted off.
 */
class Flex extends Component implements CanEntangleWithSingularRelationships, DefersLoading
{
    use CanBeDisabled;
    use CanDeferLoading;
    use CanReceiveExtraAttributes;
    use EntanglesStateWithSingularRelationship;
    use HasInlineLabel;

    /**
     * An empty row fails fast; the default exists only for the base make() signature.
     *
     * @param  array<Component>  $schema
     */
    #[\Override]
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

    /** Omitted when it means horizontal everywhere. */
    public function from(string|Closure $breakpoint): static
    {
        return $this->boundedProp(
            'from',
            $breakpoint,
            GridVocabulary::normalizeFromBreakpoint(...),
            default: null,
        );
    }

    /** "start" is omitted, and null folds onto the default. */
    public function alignment(Alignment|string|Closure|null $alignment): static
    {
        return $this->boundedProp(
            'align',
            $alignment,
            FlexVocabulary::normalizeAlignment(...),
            default: 'start',
        );
    }

    #[\Deprecated('Use alignment().')]
    public function align(Alignment|string|Closure|null $alignment): static
    {
        return $this->alignment($alignment);
    }

    /** "start" is Oriel's default (panels of unequal height top-aligned) and is omitted. */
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
     * Inherited by Actions. Pinned with a place-holding element and two observers rather than
     * `position: sticky`, which has no range to stick through here. A plain Flex has no
     * fullWidth(): its children already grow by default, and grow(false) is the off state.
     */
    public function sticky(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('sticky', $condition, false);
    }

    /**
     * A literal is guarded and compared to its default now; a closure is guarded once it resolves.
     * A null, literal or resolved, folds onto the default.
     *
     * @param  Closure(string): ?string  $normalize
     */
    private function boundedProp(string $name, Alignment|string|Closure|null $value, Closure $normalize, ?string $default): static
    {
        if (! $value instanceof Closure) {
            return $this->propUnless($name, $value === null ? $default : $normalize(self::vocabularyName($value)), $default);
        }

        /** @return string|null */
        $resolve = function () use ($value, $normalize, $name, $default): ?string {
            $resolved = $this->evaluate($value);

            if ($resolved === null) {
                return $default;
            }

            if (! is_string($resolved) && ! $resolved instanceof Alignment) {
                throw new InvalidArgumentException(sprintf('A %s() closure must resolve to a string or null.', $name));
            }

            return $normalize(self::vocabularyName($resolved));
        };

        return $this->propUnlessResolved($name, $resolve, $default);
    }

    private static function vocabularyName(Alignment|string $value): string
    {
        return $value instanceof Alignment ? $value->value : $value;
    }

    #[\Override]
    protected function type(): string
    {
        return 'flex';
    }
}
