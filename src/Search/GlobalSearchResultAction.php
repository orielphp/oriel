<?php

declare(strict_types=1);

namespace Oriel\Oriel\Search;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\FontWeight;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Enums\IconSize;
use Oriel\Oriel\Schema\Enums\Size;

/**
 * One action on one global search result. Not a node and not an `Action`: global search has no
 * protocol footprint, so a result action is a plain descriptor serialized into the endpoint's JSON
 * beside `title`, `url` and `details`.
 *
 * The keys are `Action`'s, so the renderer reads one vocabulary: `url` or `action`, `method`,
 * `color`, `disabled`, `hiddenLabel`, `urlInNewTab` (the key `openUrlInNewTab()` writes). `method`
 * and `color` are omitted at their defaults as on `Action`. `Action`'s machinery is not shared: a
 * search popup has no modal host, form or envelope and closes when a result is chosen, so
 * `requiresConfirmation()`, `schema()`, `prefill()` and `keepOpen()` would ship inert.
 *
 * v5 renders a result action through its link component, whose props map as follows. Ported:
 * `href` (as `url`), `icon`, `iconPosition`, `iconSize`, `color`, `badge`, `badgeColor`,
 * `badgeSize`, `size`, `weight`, `labelSrOnly` (as `hiddenLabel`), `target` (as
 * `openUrlInNewTab`), `tooltip`, `disabled`. `size` and `badgeSize` are typed on
 * `Schema\Enums\Size` and `iconSize` on `IconSize`, as in v5.
 *
 * Refused, because the capability does not exist here: `form` and `formId` bind to a Livewire
 * form, and there is none in a search popup; `type` matters only for a control that submits a
 * form; `loadingIndicator` is Livewire's `wire:loading`; `iconAlias` resolves through Filament's
 * alias registry, which Oriel's directly named registry has no layer for; `keyBindings` would put
 * one global shortcut on an action shown once per visible result.
 *
 * Structurally absent, because Oriel already has the behaviour: `spaMode` opts into
 * `wire:navigate`, and every Inertia navigation is already a client-side visit; `tag` chooses
 * `<a>` or `<button>`, which Oriel derives from `url` or `action`.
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

    /** The label comes first and is the visible text, as in `Action::make()`. */
    public static function make(string $label): self
    {
        return new self($label);
    }

    /**
     * Navigation: the action is an anchor performing a GET. Mutually exclusive with action(), as
     * on `Action`: a control cannot both go somewhere and change something.
     */
    public function url(string $url): self
    {
        $this->guardExclusive('action');

        $this->url = $url;

        return $this;
    }

    /**
     * Mutation: the action is a button submitting to this endpoint, a route the application
     * registered, as the search endpoint itself is.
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

    /** Typed on the six-case `IconSize`, as in v5. */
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
     * v5 resolves an unset badge size to `Size::ExtraSmall` inside `generateButtonHtml()` rather
     * than on a property, so the default lives on the renderer here (see toArray()).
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
     * v5's `labelSrOnly`, under Oriel's name for it (`HasLabel::hiddenLabel()`). An icon-only
     * action must still say what it does, so the label is hidden visually, never dropped.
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
     * Canonical minimisation, though this is not a node: an absent member is an absent key, never
     * a null. The renderer's defaults are the only place a default lives, and a result with three
     * plain actions stays small on a wire that repeats it per row.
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
