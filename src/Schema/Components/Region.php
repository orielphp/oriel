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
     * The skeleton hint, authored here. Its sibling `deferred` marker is NOT
     * authored: it is stamped onto this node at serialization from the page's
     * `regions()` declaration, so the two cannot drift (ADR-0070 D3).
     */
    public const string SKELETON_PROP = 'skeleton';

    /** The derived trigger marker, absent unless the page defers this region. */
    public const string DEFERRED_PROP = 'deferred';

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
     * A bounded hint about what the region's own space looks like while its
     * content is in flight (ADR-0070 D3).
     *
     * TWO members and no more, because both references converged on the same
     * answer independently. Filament v5's `CanBeLazy` offers exactly one author
     * hint, `protected ?string $placeholderHeight`, rendered as an empty pulsing
     * block of that height defaulting to `8rem`
     * (`packages/support/resources/views/components/loading-section.blade.php`,
     * v5.7.6 `e220b31`); it has no fluent setter at all. The live consumer's own
     * placeholder is a fixed 62px grey box with no props
     * (`ScoreSet.vue:133-140`). The line count is the one addition, and it is
     * not new vocabulary either: `OrielTable` already draws a shimmer of bars
     * for its own loading state, and its comment states the posture this
     * inherits — the skeleton is a hint about SHAPE, not a promise about what
     * lands.
     *
     * An author-authored placeholder subtree was refused rather than omitted: it
     * doubles a deferred region's schema and makes the loading state a second
     * thing to keep in step with the content, and neither reference asks for it.
     *
     * Refused on a region the page does not defer, at serialization, where the
     * declaration and the placeholder are both in view (`Envelope`). An accepted
     * setting that paints nothing is the inert control this project declines to
     * ship in its own code as much as in v5's.
     */
    public function skeleton(?string $height = null, ?int $lines = null): static
    {
        if ($height !== null && trim($height) === '') {
            throw new InvalidArgumentException('A region skeleton height must be a CSS length such as "12rem"; pass null to take the renderer default.');
        }

        if ($lines !== null && $lines < 1) {
            throw new InvalidArgumentException(sprintf('A region skeleton must draw at least one line; %d was given.', $lines));
        }

        $skeleton = array_filter(
            ['height' => $height, 'lines' => $lines],
            static fn (mixed $value): bool => $value !== null,
        );

        return $skeleton === [] ? $this : $this->prop(self::SKELETON_PROP, $skeleton);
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
