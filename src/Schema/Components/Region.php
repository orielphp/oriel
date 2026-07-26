<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;

/**
 * ADR-0039: the placeholder that marks where a region's content is rendered.
 *
 * A region is a named part of a page that reloads on its own, without the rest
 * of the page being rebuilt. The placeholder carries nothing but the name: the
 * content lives in the page's `regions` Inertia prop, under that same name,
 * because a prop is the only thing an Inertia partial reload can address. The
 * renderer resolves the name against that prop and renders the nodes it finds
 * as this node's children.
 *
 * Placement is the author's, exactly as it is for a relation manager's table
 * (ADR-0037 R3): a region is an ordinary node and goes wherever it reads best.
 *
 * The name is validated against the protocol's slot-name pattern rather than a
 * looser one, because it becomes a wire key inside `regions` and a dotted
 * segment inside an Inertia `only` header, and both want the same conservative
 * alphabet a slot name already has.
 */
final class Region extends Component
{
    /**
     * The protocol schema's slotName pattern. A region name shares it: both are
     * kebab-case wire keys.
     */
    private const string NAME_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

    /**
     * Validates a region name wherever one is written: on a placeholder here,
     * and on a declaration key in `Page::regions()`. One source of truth, so a
     * name that is legal to declare is always legal to place.
     *
     * @internal
     */
    public static function assertValidName(string $name): void
    {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Region name "%s" must be kebab-case: it becomes a wire key under "regions" and a dotted segment in an Inertia partial-reload header.',
                $name,
            ));
        }
    }

    /**
     * The name is nullable only to keep the base `make()` signature compatible;
     * a region without one cannot resolve against anything, so it is refused.
     */
    public static function make(?string $name = null): static
    {
        if ($name === null) {
            throw new InvalidArgumentException('A region must be named: Region::make($name) resolves its content from the page\'s "regions" prop under that name.');
        }

        self::assertValidName($name);

        $region = self::instantiate();
        $region->prop('name', $name);
        $region->configure();

        return $region;
    }

    /**
     * The declared name, read by the page's serialization guards (ADR-0039):
     * a placeholder with no matching declaration, and a declaration never
     * placed, are both author errors and both are refused.
     */
    public function getName(): string
    {
        $name = $this->resolveProps()['name'] ?? null;

        return is_string($name) ? $name : '';
    }

    protected function type(): string
    {
        return 'region';
    }
}
