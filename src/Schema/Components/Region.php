<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;

/**
 * The placeholder for a region: a named part of a page that reloads on its own. Its content lives
 * in the page's `regions` Inertia prop under the same name, since a prop is what a partial reload
 * can address. Placement is the author's. The name uses the slot-name alphabet because it becomes
 * a wire key and an Inertia `only` segment.
 */
final class Region extends Component
{
    /** The protocol's slotName pattern. */
    private const string NAME_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

    /**
     * Authored here; the `deferred` marker is stamped at serialization from Page::regions(), so
     * the two cannot drift.
     */
    public const string SKELETON_PROP = 'skeleton';

    public const string DEFERRED_PROP = 'deferred';

    /** The prefix the shell's render hook regions are named under (`hook-content-start`), refused to an author's region. */
    public const string HOOK_PREFIX = 'hook-';

    /** @internal */
    public static function assertNotReserved(string $name): void
    {
        if (str_starts_with($name, self::HOOK_PREFIX)) {
            throw new InvalidArgumentException(sprintf('Region name "%s" is reserved: the "%s" prefix names the shell\'s render hook regions. Pick another name.', $name, self::HOOK_PREFIX));
        }
    }

    /**
     * One validator for placeholders and for Page::regions() keys.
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

    /** Nullable only for the base make() signature; a nameless region is refused. */
    #[\Override]
    public static function make(?string $name = null): static
    {
        if ($name === null) {
            throw new InvalidArgumentException('A region must be named: Region::make($name) resolves its content from the page\'s "regions" prop under that name.');
        }

        self::assertValidName($name);
        self::assertNotReserved($name);

        $region = self::instantiate();
        $region->prop('name', $name);
        $region->configure();

        return $region;
    }

    /**
     * A bounded hint about the region's space while in flight: a height, as v5's CanBeLazy
     * placeholder height, plus a line count for the shimmer. An authored placeholder subtree is
     * refused (a second schema to keep in step). Refused on a region the page does not defer, where
     * it would paint nothing.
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
     * @internal A lazy widget's placeholder takes the drawn shape of the widget it stands for, so
     * nothing below it moves when it fills; v5's keeps the widget's box at `$placeholderHeight`. A
     * grid of widgets (a band of stats) draws one skeleton per member laid out by the same columns,
     * so it holds the band's box at every breakpoint.
     */
    public function placeholderFor(Component $widget): static
    {
        return $this->prop(self::SKELETON_PROP, self::skeletonOf($widget));
    }

    /** @return array<string, mixed> */
    private static function skeletonOf(Component $widget): array
    {
        if ($widget instanceof Grid) {
            return array_filter([
                'shape' => 'grid',
                'columns' => $widget->resolveProps()['columns'] ?? null,
                'items' => array_map(self::skeletonOf(...), array_values(array_filter($widget->componentChildren(), static fn (Component $child): bool => $child->isVisible()))),
            ], static fn (mixed $value): bool => $value !== null);
        }

        return array_filter([
            'shape' => match (true) {
                $widget instanceof Stat => 'stat',
                $widget instanceof Chart => 'chart',
                default => 'card',
            },
            'height' => $widget->getPlaceholderHeight(),
            'lines' => $widget instanceof Stat ? ($widget->hasDescription() ? 3 : 2) : null,
            'chart' => $widget instanceof Stat && $widget->hasChart() ? true : null,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @internal The lazy widget band this region belongs to. A band's regions load in one request
     * when the band comes into view, as v5's lazy widgets wait for the viewport and its stats
     * overview is one widget; the renderer asks for every region of the band at once.
     */
    public function band(string $band): static
    {
        return $this->prop('band', $band);
    }

    /**
     * For the page's guards: an undeclared placeholder and an unplaced declaration are both
     * refused.
     */
    public function getName(): string
    {
        $name = $this->resolveProps()['name'] ?? null;

        return is_string($name) ? $name : '';
    }

    #[\Override]
    protected function type(): string
    {
        return 'region';
    }
}
