<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * When a deferred region asks for its own content.
 *
 * A string on the wire rather than a pair of booleans, because the state has three values: not
 * deferred, deferred on load, deferred on visible. Vue coerces an absent boolean prop to `false`,
 * which would collapse "not deferred" and "deferred on load" silently. The key is omitted when the
 * region is not deferred.
 *
 * The cases ride different Inertia prop types and fail differently. `Load` is `Inertia::defer()`,
 * advertised in the page payload's `deferredProps` and fetched by Inertia's client once the
 * component swaps in. `Visible` is `Inertia::optional()`, advertised nowhere and fetched when the
 * renderer's IntersectionObserver sees the region.
 *
 * v5 has only `Visible`'s counterpart: `CanBeLazy` injects `x-intersect`, so a v5 widget is
 * viewport-triggered. `Load` covers a region that should fetch as soon as the page mounts.
 */
enum DeferTrigger: string
{
    case Load = 'load';
    case Visible = 'visible';
}
