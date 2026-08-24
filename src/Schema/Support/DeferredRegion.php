<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Enums\DeferTrigger;

/**
 * A region's content factory, plus the declaration that it should not be
 * resolved on the page's first paint (ADR-0070).
 *
 * ## Why this is declared here and not on the placeholder
 *
 * The obvious spelling is `Region::make('live')->deferred()` in `content()`,
 * beside the other presentation choices. It cannot work, and the reason is the
 * one ADR-0039 R1b already paid for. `Page::regionProps()` builds the `regions`
 * prop on EVERY request, before Inertia has filtered anything, so to learn from
 * a placeholder whether a region is deferred it would first have to build
 * `content()` — which rebuilds the parent form, refills it, and re-runs its
 * queries on every region partial. That is precisely the cost regions exist to
 * avoid, so the deferral rides the declaration, where reading it is free.
 *
 * The author still writes the region's name exactly twice, as they did before
 * this record; nothing new is duplicated. The wire marker on the placeholder is
 * DERIVED from this declaration at serialization rather than authored a third
 * time (`Envelope::withDeferredRegions()`), so the two cannot drift.
 *
 * The SKELETON is the other half and it does live on the placeholder
 * (`Region::skeleton()`), because a height and a line count are presentation,
 * and presentation belongs where the author is looking at the layout. A
 * skeleton declared on a region that is not deferred is refused rather than
 * ignored, since an accepted setting that does nothing is the inert control
 * this project declines to ship.
 */
final class DeferredRegion
{
    /**
     * Raised from BOTH setters rather than from whichever happens to run
     * second. The two calls may arrive in either order, and a guard on one side
     * only would accept `group('x')->whenVisible()` while refusing its mirror,
     * which is the order-dependent acceptance the ADR-0017 amendment rule exists
     * to stop.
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
     * Switches this region to Filament v5's own trigger: the content is asked
     * for when the region scrolls into view rather than immediately after the
     * page paints.
     *
     * The two are not interchangeable and the docs say so. A `Visible` region
     * rides `Inertia::optional()`, which is not `Rescuable`, so a failure inside
     * it is Inertia's page-level dialog rather than the contained, retryable
     * error state a `Load` region gets (D4a, elected against the session's
     * recommendation and recorded as a divergence between the two modes).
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
     * Co-groups this region with others into ONE deferred request.
     *
     * The default is the region's OWN NAME, which is what makes the elected D1
     * mapping true: one card is one region, so N cards resolve in N parallel
     * requests, exactly as the consumer's own N `mounted()` fetches do. Inertia's
     * own default is the literal string `default`, which would put every deferred
     * region on a page into a single request and serialise the slow one in front
     * of the fast ones.
     *
     * Grouping applies to `Load` only. A `Visible` region is fetched by its own
     * observer when its own position says so, so a shared group would have to
     * mean either "fetch siblings early" or "wait for the last sibling", and
     * neither is a thing an author asked for; it is refused rather than ignored.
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
     * The Inertia defer group, defaulting to the region's own name per the
     * reasoning on `group()`. Validated against the same pattern the name is,
     * because it becomes a key in the page payload's `deferredProps` map.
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
