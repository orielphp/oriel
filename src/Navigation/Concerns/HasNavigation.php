<?php

declare(strict_types=1);

namespace Oriel\Oriel\Navigation\Concerns;

/**
 * v5's navigation statics on a Resource or a Page, read by `OrielNavigation`. The icon is a name
 * in the renderer's icon registry and the group a plain string, where v5 also takes enums.
 */
trait HasNavigation
{
    protected static ?string $navigationLabel = null;

    protected static ?string $navigationIcon = null;

    protected static ?string $navigationGroup = null;

    /** Lower first; an unsorted item counts as -1, as in v5. */
    protected static ?int $navigationSort = null;

    /** A plain string, where v5 also takes Htmlable: markup is not passed through on the wire. */
    protected static ?string $navigationBadgeTooltip = null;

    /** False keeps a reachable destination out of the navigation. */
    protected static bool $shouldRegisterNavigation = true;

    abstract public static function getNavigationLabel(): string;

    public static function getNavigationIcon(): ?string
    {
        return static::$navigationIcon;
    }

    public static function getNavigationGroup(): ?string
    {
        return static::$navigationGroup;
    }

    public static function getNavigationSort(): ?int
    {
        return static::$navigationSort;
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
