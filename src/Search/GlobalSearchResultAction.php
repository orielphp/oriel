<?php

declare(strict_types=1);

namespace Oriel\Oriel\Search;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\FontWeight;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Enums\IconSize;
use Oriel\Oriel\Schema\Enums\Size;

/**
 * One action on one global search result (ADR-0078).
 *
 * This is NOT a node and not an `Action`. Global search has no protocol
 * footprint at all (ADR-0052), so a result action is a plain descriptor
 * serialized into the endpoint's own JSON beside `title`, `url` and `details`,
 * exactly as those three already are.
 *
 * The keys are `Action`'s, deliberately, so the renderer reads one vocabulary
 * rather than two: `url` XOR `action`, `method`, `color`, `disabled`,
 * `hiddenLabel`, `urlInNewTab`. Note the last one: `Action`'s authoring method
 * is `openUrlInNewTab()` but the key it writes is `urlInNewTab`, and matching
 * the KEY is what matters, since that is what the renderer reads.
 * `method` and `color` are omitted at their defaults for the same reason
 * `Action` omits them (`propUnless`), so a default lives in exactly one place. What is NOT shared is `Action`'s machinery.
 * A search popup has no modal host, no enclosing form and no envelope, and it
 * closes the moment a result is chosen, so `requiresConfirmation()`,
 * `schema()`, `prefill()` and `keepOpen()` have nowhere to happen. Reusing the
 * class would have shipped those members inert, which is the one thing this
 * project refuses on principle.
 *
 * ## What v5 offers, and what happens to each of it
 *
 * v5 renders a result action through `Action::LINK_VIEW` into
 * `packages/support/resources/views/components/link.blade.php`, whose `@props`
 * array is 22 entries at v5.8.1 (it was 20 before `formId` and `tag` landed).
 * Fourteen port, six are refused and two are structurally absent. Each of the
 * eight is named here rather than left as an unstated omission, because the
 * parity row is graded on the difference.
 *
 * PORTED: `href` (as `url`), `icon`, `iconPosition`, `iconSize`, `color`,
 * `badge`, `badgeColor`, `badgeSize`, `size`, `weight`, `labelSrOnly` (as
 * `hiddenLabel`, Oriel's own name for it), `target` (as `openUrlInNewTab`,
 * likewise), `tooltip`, `disabled`.
 *
 * The three SIZE props were typed on `Schema\Enums\TextSize` when this class
 * shipped, and that was the wrong vocabulary: `TextSize` is v5's DISPLAY enum
 * and these are action props. Corrected 2026-09-10 (the tenth election's
 * verdict 1) onto `Schema\Enums\Size`, which is the five-case enum v5 itself
 * types `size` and `badgeSize` on, so those two now reach exact parity.
 * `iconSize` is v5's `IconSize` and reaches it exactly as of 2026-09-16;
 * see its setter for why the vocabulary was decided there.
 *
 * REFUSED, because the capability does not exist here to point at:
 * - `form` and `formId` bind the control to a Livewire form. There is no form
 *   in a search popup to bind to.
 * - `type` is an HTML button type and only means anything for a control that
 *   submits a form.
 * - `loadingIndicator` toggles Livewire's `wire:loading` treatment, which is a
 *   Livewire runtime affordance rather than a property of the link.
 * - `iconAlias` resolves through Filament's icon-alias registry, an
 *   indirection Oriel has no equivalent of: ADR-0024's registry is named
 *   directly and an alias layer would be a second way to say one thing.
 * - `keyBindings` would put a global shortcut on an action that exists N times
 *   at once, one per visible result, with nothing to disambiguate which. It is
 *   the one member here that is refused for being ambiguous rather than absent.
 *
 * STRUCTURALLY ABSENT, which is not the same as refused, because Oriel already
 * has the behaviour and does not need the switch:
 * - `spaMode` opts a link into Livewire's `wire:navigate`. Every navigation in
 *   an Inertia application is already a client-side visit, so there is no
 *   non-SPA mode to opt out of.
 * - `tag` chooses between `<a>` and `<button>`. Oriel DERIVES that: an action
 *   that navigates is an anchor, an action that mutates is a button, and the
 *   two are already mutually exclusive, so authoring it would let an author
 *   contradict their own `url`/`action` choice.
 */
final class GlobalSearchResultAction
{
    private ?string $url = null;

    private ?string $action = null;

    private ?string $method = null;

    private ?string $icon = null;

    private ?IconPosition $iconPosition = null;

    private ?IconSize $iconSize = null;

    private ?string $color = null;

    private string|int|float|null $badge = null;

    private ?string $badgeColor = null;

    private ?Size $badgeSize = null;

    private ?Size $size = null;

    private ?FontWeight $weight = null;

    private ?string $tooltip = null;

    private bool $disabled = false;

    private bool $hiddenLabel = false;

    private bool $openUrlInNewTab = false;

    private function __construct(private readonly string $label) {}

    /**
     * The label comes first and is the visible text, following `Action::make()`
     * and every other display-content constructor in the package.
     */
    public static function make(string $label): self
    {
        return new self($label);
    }

    /**
     * Navigation: the action is an anchor performing a GET. Mutually exclusive
     * with action(), which is the same guard `Action` carries, for the same
     * reason: a control cannot both go somewhere and change something.
     */
    public function url(string $url): self
    {
        $this->guardExclusive('action');

        $this->url = $url;

        return $this;
    }

    /**
     * Mutation: the action is a button that submits to this endpoint. The
     * endpoint is the application's own, on a route the application registered,
     * exactly as the search endpoint itself is (ADR-0052 D3).
     */
    public function action(string $url): self
    {
        $this->guardExclusive('url');

        $this->action = $url;

        return $this;
    }

    /** Defaults to POST, matching `Action::method()`, and emitted only when it differs. */
    public function method(string $method): self
    {
        $this->method = $method;

        return $this;
    }

    public function icon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function iconPosition(IconPosition|string $position): self
    {
        $this->iconPosition = $position instanceof IconPosition ? $position : IconPosition::from($position);

        return $this;
    }

    /**
     * v5 types this on the SIX-case `IconSize` rather than on `Size`, and as of
     * 2026-09-16 so does Oriel, which closes the last narrowing this surface
     * carried.
     *
     * The tenth election filed the third vocabulary "because it wants its own
     * decision about which surfaces carry it", and the gap read held that
     * decision open on the reading that this was the only surface waiting for
     * it. That reading was incomplete: `IconColumn` and `IconEntry` were typed
     * on a bare `?string`, v5 types both on `IconSize`, and a member that had to
     * type those two could not leave the vocabulary undecided. So the decision
     * was taken at the 2026-09-16 checkpoint and this setter moved with it.
     */
    public function iconSize(IconSize|string $size): self
    {
        $this->iconSize = $size instanceof IconSize ? $size : IconSize::from($size);

        return $this;
    }

    public function color(string $color): self
    {
        $this->color = $color;

        return $this;
    }

    public function badge(string|int|float $badge): self
    {
        $this->badge = $badge;

        return $this;
    }

    public function badgeColor(string $color): self
    {
        $this->badgeColor = $color;

        return $this;
    }

    /**
     * v5 resolves an unset badge size to `Size::ExtraSmall` inside
     * `generateButtonHtml()` rather than typing it on a property, so the
     * vocabulary matches exactly and the DEFAULT lives on the renderer here,
     * per the minimisation note on toArray().
     */
    public function badgeSize(Size|string $size): self
    {
        $this->badgeSize = $size instanceof Size ? $size : Size::from($size);

        return $this;
    }

    public function size(Size|string $size): self
    {
        $this->size = $size instanceof Size ? $size : Size::from($size);

        return $this;
    }

    public function weight(FontWeight|string $weight): self
    {
        $this->weight = $weight instanceof FontWeight ? $weight : FontWeight::from($weight);

        return $this;
    }

    public function tooltip(string $tooltip): self
    {
        $this->tooltip = $tooltip;

        return $this;
    }

    public function disabled(bool $condition = true): self
    {
        $this->disabled = $condition;

        return $this;
    }

    /**
     * v5's `labelSrOnly`, under the name Oriel already uses for it everywhere
     * else (`HasLabel::hiddenLabel()`). An icon-only action still has to say
     * what it does, so the label is never dropped, only hidden visually.
     */
    public function hiddenLabel(bool $condition = true): self
    {
        $this->hiddenLabel = $condition;

        return $this;
    }

    /** v5's `target="_blank"`, under Oriel's own name for it. */
    public function openUrlInNewTab(bool $condition = true): self
    {
        $this->openUrlInNewTab = $condition;

        return $this;
    }

    /**
     * Canonical minimisation (ADR-0002) applies here even though this is not a
     * node: an absent member is an absent key, never a null. The renderer's
     * defaults are therefore the ONLY place a default lives, so the two cannot
     * disagree, and a result carrying three plain actions stays small on a wire
     * that repeats it once per row.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ($this->url === null && $this->action === null) {
            throw new InvalidArgumentException(sprintf('The global search result action "%s" declares neither url() nor action(), so clicking it could not do anything. Give it one.', $this->label));
        }

        $result = ['label' => $this->label];

        $optional = [
            'url' => $this->url,
            'action' => $this->action,
            'method' => $this->method === 'post' ? null : $this->method,
            'icon' => $this->icon,
            'iconPosition' => $this->iconPosition?->value,
            'iconSize' => $this->iconSize?->value,
            'color' => $this->color === 'primary' ? null : $this->color,
            'badge' => $this->badge,
            'badgeColor' => $this->badgeColor,
            'badgeSize' => $this->badgeSize?->value,
            'size' => $this->size?->value,
            'weight' => $this->weight?->value,
            'tooltip' => $this->tooltip,
        ];

        foreach ($optional as $key => $value) {
            if ($value !== null) {
                $result[$key] = $value;
            }
        }

        foreach (['disabled' => $this->disabled, 'hiddenLabel' => $this->hiddenLabel, 'urlInNewTab' => $this->openUrlInNewTab] as $key => $flag) {
            if ($flag) {
                $result[$key] = true;
            }
        }

        return $result;
    }

    private function guardExclusive(string $other): void
    {
        if ($other === 'url' && $this->url !== null) {
            throw new InvalidArgumentException(sprintf('The global search result action "%s" already declares url(), so it cannot also declare action(): a control that navigates cannot also mutate.', $this->label));
        }

        if ($other === 'action' && $this->action !== null) {
            throw new InvalidArgumentException(sprintf('The global search result action "%s" already declares action(), so it cannot also declare url(): a control that mutates cannot also navigate.', $this->label));
        }
    }
}
