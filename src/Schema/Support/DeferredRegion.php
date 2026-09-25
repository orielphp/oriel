<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Enums\DeferTrigger;

/**
 * A region's content factory, plus the declaration that it should not resolve on the page's first
 * paint.
 *
 * Declared here rather than on the placeholder: `Page::regionProps()` builds the `regions` prop on
 * every request before Inertia filters, so reading the deferral off a placeholder would mean
 * building `content()` (the parent form, its fill and its queries) on every region partial. The
 * placeholder's wire marker is derived from this declaration at serialization
 * (`Envelope::withDeferredRegions()`), so the two cannot drift.
 *
 * The skeleton lives on the placeholder (`Region::skeleton()`), because a height and a line count
 * are presentation. A skeleton on a region that is not deferred is refused rather than ignored.
 */
final class DeferredRegion
{
    /**
     * Raised from both setters: the calls may come in either order, and a guard on one side only
     * would accept `group('x')->whenVisible()` while refusing its mirror.
     */
    private const string GROUP_CONFLICT = 'group() applies to a load-triggered deferred region only. A whenVisible() region is fetched when its own position comes into view, so it has nothing to batch with.';

    private DeferTrigger $trigger = DeferTrigger::Load;

    private ?string $group = null;

    /**
     * @param  Closure(): array<mixed>  $factory
     */
    private function __construct(private readonly Closure $factory) {}

    /**
     * @param  Closure(): array<mixed>  $factory
     */
    public static function make(Closure $factory): self
    {
        return new self($factory);
    }

    /**
     * Switches this region to v5's trigger: the content is fetched when the region scrolls into
     * view rather than right after the page paints. The two are not interchangeable: a `Visible`
     * region rides `Inertia::optional()`, which is not `Rescuable`, so a failure inside it is
     * Inertia's page-level dialog rather than the contained, retryable error a `Load` region gets.
     */
    public function whenVisible(bool $condition = true): self
    {
        if ($condition && $this->group !== null) {
            throw new InvalidArgumentException(self::GROUP_CONFLICT);
        }

        $this->trigger = $condition ? DeferTrigger::Visible : DeferTrigger::Load;

        return $this;
    }

    /**
     * Co-groups this region with others into one deferred request. The default is the region's own
     * name, so N cards resolve in N parallel requests; Inertia's default, the literal `default`,
     * would put every deferred region in one request and serialise the slow one in front of the
     * fast ones.
     *
     * Grouping applies to `Load` only. A `Visible` region is fetched by its own observer, so a
     * shared group would mean fetching siblings early or waiting for the last, neither of which an
     * author asked for; it is refused.
     */
    public function group(string $group): self
    {
        if ($group === '') {
            throw new InvalidArgumentException('A deferred region group must not be empty: it is the key Inertia batches deferred props under.');
        }

        if ($this->trigger === DeferTrigger::Visible) {
            throw new InvalidArgumentException(self::GROUP_CONFLICT);
        }

        $this->group = $group;

        return $this;
    }

    public function trigger(): DeferTrigger
    {
        return $this->trigger;
    }

    /**
     * The Inertia defer group, defaulting to the region's own name (see `group()`). Validated
     * against the name's pattern, because it becomes a key in the page payload's `deferredProps`
     * map.
     */
    public function groupFor(string $name): string
    {
        if ($this->group === null) {
            return $name;
        }

        Region::assertValidName($this->group);

        return $this->group;
    }

    /**
     * @return Closure(): array<mixed>
     */
    public function factory(): Closure
    {
        return $this->factory;
    }
}
