<?php

declare(strict_types=1);

namespace Oriel\Oriel\Navigation\Concerns;

use Oriel\Oriel\Clusters\Cluster;
use Oriel\Oriel\Navigation\NavigationItem;
use Oriel\Oriel\Navigation\OrielNavigation;

/**
 * v5's navigation statics on a Resource or a Page, read by `OrielNavigation`. The icon is a name
 * in the renderer's icon registry and the group a plain string, where v5 also takes enums.
 */
trait HasNavigation
{
    protected static ?string $navigationLabel = null;

    protected static ?string $navigationIcon = null;

    /** Drawn instead of the icon while the item is active, v5's static. */
    protected static ?string $activeNavigationIcon = null;

    protected static ?string $navigationGroup = null;

    /** The label of another item in the same group to nest under, one level deep, as v5's static. */
    protected static ?string $navigationParentItem = null;

    /** Lower first; an unsorted item counts as -1, as in v5. */
    protected static ?int $navigationSort = null;

    /** A plain string, where v5 also takes Htmlable: markup is not passed through on the wire. */
    protected static ?string $navigationBadgeTooltip = null;

    /**
     * The cluster this page or resource belongs to (ADR-0181), v5's static. It then leaves the
     * sidebar list for its cluster's item and draws the cluster's sub navigation.
     *
     * @var class-string<Cluster>|null
     */
    protected static ?string $cluster = null;

    /** False keeps a reachable destination out of the navigation. */
    protected static bool $shouldRegisterNavigation = true;

    abstract public static function getNavigationLabel(): string;

    public static function getNavigationIcon(): ?string
    {
        return static::$navigationIcon;
    }

    public static function getActiveNavigationIcon(): ?string
    {
        return static::$activeNavigationIcon;
    }

    /** @return class-string<Cluster>|null */
    public static function getCluster(): ?string
    {
        return static::$cluster;
    }

    public static function getNavigationGroup(): ?string
    {
        return static::$navigationGroup;
    }

    public static function getNavigationParentItem(): ?string
    {
        return static::$navigationParentItem;
    }

    public static function getNavigationSort(): ?int
    {
        return static::$navigationSort;
    }

    /** Where the item opens: the routed url of a page, overridden by a resource for its list. */
    public static function getNavigationUrl(): ?string
    {
        return OrielNavigation::urlFor(static::class);
    }

    /**
     * The sidebar entries this class contributes, v5's method. The default is the one item the
     * statics describe; override it to list several, or to give an item `isActiveWhen()`. The
     * `shouldRegisterNavigation()` and access gates still apply to the class as a whole.
     *
     * @return list<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make(static::getNavigationLabel())
                ->url(static::getNavigationUrl())
                ->icon(static::getNavigationIcon())
                ->activeIcon(static::getActiveNavigationIcon())
                ->group(static::getNavigationGroup())
                ->parentItem(static::getNavigationParentItem())
                ->sort(static::getNavigationSort())
                ->badge(static::getNavigationBadge(...), static::getNavigationBadgeColor(...))
                ->badgeTooltip(static::getNavigationBadgeTooltip(...)),
        ];
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }

    /**
     * Run on every full page visit for a listed item, so cache an expensive count yourself. Null or
     * blank sends no badge.
     */
    public static function getNavigationBadge(): ?string
    {
        return null;
    }

    /** Read only when there is a badge, and sent beside its value unless blank, as v5 draws none. */
    public static function getNavigationBadgeTooltip(): ?string
    {
        return static::$navigationBadgeTooltip;
    }

    /**
     * One of `danger`, `gray`, `info`, `primary`, `success` or `warning`, or a color name the
     * application defines as CSS tokens, read only when there is a badge. Null draws a neutral badge, where v5's is primary.
     */
    public static function getNavigationBadgeColor(): ?string
    {
        return null;
    }
}
