<?php

declare(strict_types=1);

namespace Oriel\Oriel\Clusters;

use Illuminate\Support\Str;
use Oriel\Oriel\Navigation\Concerns\HasNavigation;
use Oriel\Oriel\Navigation\NavigationItem;
use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;

/**
 * v5's cluster (ADR-0181): a group of pages and resources that share one navigation item and a
 * sub navigation. It has no route and no registry. A page or resource names it with `$cluster`, and
 * the cluster is found through its members. Its url is its first member's, so a reader never lands
 * on a page of its own.
 */
abstract class Cluster
{
    use HasNavigation;

    protected static ?string $clusterBreadcrumb = null;

    protected static ?string $title = null;

    protected static ?string $slug = null;

    protected static bool $shouldRegisterSubNavigation = true;

    protected static ?SubNavigationPosition $subNavigationPosition = null;

    #[\Override]
    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? static::$title ?? self::derivedLabel();
    }

    public static function getClusterBreadcrumb(): string
    {
        return static::$clusterBreadcrumb ?? static::$title ?? self::derivedLabel();
    }

    /** The class basename minus "Cluster", kebab cased: the path segment a clustered resource's routes sit under. */
    public static function getSlug(): string
    {
        return static::$slug ?? Str::of(class_basename(static::class))->beforeLast('Cluster')->kebab()->slug()->toString();
    }

    public static function canAccess(): bool
    {
        return true;
    }

    public static function shouldRegisterSubNavigation(): bool
    {
        return static::$shouldRegisterSubNavigation;
    }

    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        return static::$subNavigationPosition ?? SubNavigationPosition::Start;
    }

    /** v5 lists a cluster only while the reader may open at least one member. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation && OrielNavigation::clusterUrl(static::class) !== null;
    }

    /** The first member the reader may open, in the order the sub navigation draws them. */
    public static function getNavigationUrl(): ?string
    {
        return OrielNavigation::clusterUrl(static::class);
    }

    /**
     * The cluster is current on every page of every member, which a route pattern answers in v5
     * and the members' own paths answer here.
     *
     * @return list<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        $cluster = static::class;
        $item = NavigationItem::make(static::getNavigationLabel())
            ->url(static::getNavigationUrl())
            ->icon(static::getNavigationIcon())
            ->activeIcon(static::getActiveNavigationIcon())
            ->group(static::getNavigationGroup())
            ->sort(static::getNavigationSort())
            ->badge(static::getNavigationBadge(...), static::getNavigationBadgeColor(...))
            ->badgeTooltip(static::getNavigationBadgeTooltip(...))
            ->isActiveWhen(static fn (): bool => OrielNavigation::clusterHolds($cluster, request()->path()));

        return [$item];
    }

    private static function derivedLabel(): string
    {
        return Str::of(class_basename(static::class))->beforeLast('Cluster')->kebab()->replace('-', ' ')->title()->toString();
    }
}
