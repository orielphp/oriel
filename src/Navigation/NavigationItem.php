<?php

declare(strict_types=1);

namespace Oriel\Oriel\Navigation;

use Closure;
use Illuminate\Container\Container;
use InvalidArgumentException;

/**
 * One entry of the sidebar, v5's `NavigationItem` (ADR-0181). A Resource or Page builds its own
 * through `getNavigationItems()`; an application or package adds more with
 * `Oriel::navigationItems()`. Every closure runs when the navigation is built, once per full visit.
 */
final class NavigationItem
{
    /** v5's six named badge colours. */
    public const array BADGE_COLORS = ['danger', 'gray', 'info', 'primary', 'success', 'warning'];

    /** A color the application defines as CSS tokens (ADR-0178), which the renderer draws by this name shape. */
    private const string CUSTOM_COLOR_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

    private string|Closure|null $url = null;

    private bool|Closure $newTab = false;

    private string|Closure|null $icon = null;

    private string|Closure|null $activeIcon = null;

    private string|Closure|null $group = null;

    private int|Closure|null $sort = null;

    private string|Closure|null $badge = null;

    private string|Closure|null $badgeColor = null;

    private string|Closure|null $badgeTooltip = null;

    private bool|Closure $hidden = false;

    private bool|Closure $visible = true;

    private ?Closure $activeWhen = null;

    private string|Closure|null $parentItem = null;

    private function __construct(private string|Closure $label) {}

    public static function make(string|Closure $label): self
    {
        return new self($label);
    }

    public function label(string|Closure $label): self
    {
        $this->label = $label;

        return $this;
    }

    /** An item with no url is left out. An absolute url may open in a new tab. */
    public function url(string|Closure|null $url, bool|Closure $shouldOpenInNewTab = false): self
    {
        $this->url = $url;
        $this->newTab = $shouldOpenInNewTab;

        return $this;
    }

    public function openUrlInNewTab(bool|Closure $condition = true): self
    {
        $this->newTab = $condition;

        return $this;
    }

    public function icon(string|Closure|null $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    /** Drawn instead of the icon while the item is active. */
    public function activeIcon(string|Closure|null $icon): self
    {
        $this->activeIcon = $icon;

        return $this;
    }

    public function group(string|Closure|null $group): self
    {
        $this->group = $group;

        return $this;
    }

    /**
     * Nests this item one level under the item of the same group with this label, as v5's
     * `parentItem()` does. The parent needs an icon, and a mistake in the name throws.
     */
    public function parentItem(string|Closure|null $label): self
    {
        $this->parentItem = $label;

        return $this;
    }

    /** Lower first; an unsorted item counts as -1, as in v5. */
    public function sort(int|Closure|null $sort): self
    {
        $this->sort = $sort;

        return $this;
    }

    public function badge(string|Closure|null $value, string|Closure|null $color = null): self
    {
        $this->badge = $value;
        $this->badgeColor = $color;

        return $this;
    }

    public function badgeTooltip(string|Closure|null $tooltip): self
    {
        $this->badgeTooltip = $tooltip;

        return $this;
    }

    public function visible(bool|Closure $condition = true): self
    {
        $this->visible = $condition;

        return $this;
    }

    public function hidden(bool|Closure $condition = true): self
    {
        $this->hidden = $condition;

        return $this;
    }

    /**
     * Replaces the url prefix match for this item: it is active exactly when the closure answers
     * true, and no other item's match is affected by it.
     */
    public function isActiveWhen(?Closure $callback): self
    {
        $this->activeWhen = $callback;

        return $this;
    }

    /** @internal */
    public function groupName(): ?string
    {
        return self::text($this->group);
    }

    /** @internal */
    public function parentName(): ?string
    {
        return self::text($this->parentItem);
    }

    /** @internal */
    public function sortOrder(): int
    {
        $sort = self::value($this->sort);

        return is_int($sort) ? $sort : -1;
    }

    /**
     * The wire item, or null when it is hidden or has no url.
     *
     * @return array{label: string, url: string, icon?: string, activeIcon?: string, badge?: array{value: string, color?: string, tooltip?: string}, active?: bool, external?: true, children?: list<array<string, mixed>>}|null
     */
    public function toArray(): ?array
    {
        if (self::value($this->hidden) || ! self::value($this->visible)) {
            return null;
        }

        $url = self::text($this->url);

        if ($url === null) {
            return null;
        }

        $item = ['label' => self::text($this->label) ?? '', 'url' => $url];

        foreach (['icon' => $this->icon, 'activeIcon' => $this->activeIcon] as $key => $icon) {
            if (($icon = self::text($icon)) !== null) {
                $item[$key] = $icon;
            }
        }

        $badge = self::text($this->badge);

        if ($badge !== null) {
            $item['badge'] = ['value' => $badge];
            $color = self::text($this->badgeColor);

            if ($color !== null && ! in_array($color, self::BADGE_COLORS, true) && preg_match(self::CUSTOM_COLOR_PATTERN, $color) !== 1) {
                throw new InvalidArgumentException(sprintf(
                    'The navigation item "%s" has the badge color "%s". A navigation badge takes one of "%s", a color name the application defines as CSS tokens (matching %s), or null for a neutral badge.',
                    $item['label'],
                    $color,
                    implode('", "', self::BADGE_COLORS),
                    trim(self::CUSTOM_COLOR_PATTERN, '/'),
                ));
            }

            if ($color !== null) {
                $item['badge']['color'] = $color;
            }

            if (($tooltip = self::text($this->badgeTooltip)) !== null) {
                $item['badge']['tooltip'] = $tooltip;
            }
        }

        if ($this->activeWhen !== null) {
            $item['active'] = (bool) self::value($this->activeWhen);
        }

        if (self::value($this->newTab)) {
            $item['external'] = true;
        }

        return $item;
    }

    /** A resolved string, or null when blank. */
    private static function text(mixed $value): ?string
    {
        $value = self::value($value);

        return is_scalar($value) && filled($value) ? (string) $value : null;
    }

    private static function value(mixed $value): mixed
    {
        return $value instanceof Closure ? Container::getInstance()->call($value) : $value;
    }
}
