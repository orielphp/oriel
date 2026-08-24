<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * When a deferred region asks for its own content (ADR-0070 D2b).
 *
 * A STRING on the wire rather than a pair of booleans, because the state is
 * three valued: not deferred at all, deferred on load, deferred on visible. Vue
 * coerces an absent boolean prop to `false` rather than `undefined`, the trap
 * ADR-0027, ADR-0032 and the ADR-0059 amendment each recorded, which here would
 * collapse "not deferred" and "deferred on load" into one another silently. The
 * key is omitted entirely when the region is not deferred, so canonical
 * minimisation still gives the default no bytes.
 *
 * The two cases are not two flavours of one mechanism: they ride different
 * Inertia prop types and, per D4a, they fail differently. `Load` is
 * `Inertia::defer()`, which advertises itself in the page payload's
 * `deferredProps` and is fetched by Inertia's own client the moment the
 * component swaps in. `Visible` is `Inertia::optional()`, which advertises
 * nothing and is fetched only when the renderer's IntersectionObserver says the
 * region has come into view.
 *
 * Filament v5 has one of these rather than two, and it is this one's sibling:
 * `CanBeLazy` emits `['lazy' => true]` into Livewire's `SupportLazyLoading`,
 * which injects `x-intersect`, so a v5 widget is viewport triggered
 * (`packages/support/src/Concerns/CanBeLazy.php:9`, verified at v5.7.6
 * `e220b31`). `Visible` is therefore the v5 literal case and `Load` is the one
 * the live consumer actually built (`ScoreSet.vue:113`, a bare `mounted()`).
 */
enum DeferTrigger: string
{
    case Load = 'load';
    case Visible = 'visible';
}
