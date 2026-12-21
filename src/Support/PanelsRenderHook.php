<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support;

/**
 * The page hooks the server can serve, each named after v5's `PanelsRenderHook` constant. A case
 * exists only where Oriel composes the hooked nodes into the page's own envelope; a v5 hook that
 * draws in the Vue shell has no case until the renderer serves it.
 */
enum PanelsRenderHook: string
{
    case PageStart = 'page.start';
    case PageEnd = 'page.end';
    case SimplePageStart = 'simple-page.start';
    case SimplePageEnd = 'simple-page.end';
    case PageHeaderHeadingBefore = 'page.header.heading.before';
    case PageHeaderHeadingAfter = 'page.header.heading.after';
    case PageHeaderActionsBefore = 'page.header.actions.before';
    case PageHeaderActionsAfter = 'page.header.actions.after';
    case PageHeaderWidgetsBefore = 'page.header-widgets.before';
    case PageHeaderWidgetsAfter = 'page.header-widgets.after';
    case PageHeaderWidgetsStart = 'page.header-widgets.start';
    case PageHeaderWidgetsEnd = 'page.header-widgets.end';
    case PageFooterWidgetsBefore = 'page.footer-widgets.before';
    case PageFooterWidgetsAfter = 'page.footer-widgets.after';
    case PageFooterWidgetsStart = 'page.footer-widgets.start';
    case PageFooterWidgetsEnd = 'page.footer-widgets.end';
    case ResourceRelationManagerBefore = 'resource.relation-manager.before';
    case ResourceRelationManagerAfter = 'resource.relation-manager.after';
    case ResourcePagesListRecordsTableBefore = 'resource.pages.list-records.table.before';
    case ResourcePagesListRecordsTableAfter = 'resource.pages.list-records.table.after';
    case ResourcePagesManageRelatedRecordsTableBefore = 'resource.pages.manage-related-records.table.before';
    case ResourcePagesManageRelatedRecordsTableAfter = 'resource.pages.manage-related-records.table.after';
    case PageSubNavigationStartBefore = 'page.sub-navigation.start.before';
    case PageSubNavigationStartAfter = 'page.sub-navigation.start.after';
    case PageSubNavigationTopBefore = 'page.sub-navigation.top.before';
    case PageSubNavigationTopAfter = 'page.sub-navigation.top.after';
    case PageSubNavigationEndBefore = 'page.sub-navigation.end.before';
    case PageSubNavigationEndAfter = 'page.sub-navigation.end.after';
    case PageSubNavigationSidebarBefore = 'page.sub-navigation.sidebar.before';
    case PageSubNavigationSidebarAfter = 'page.sub-navigation.sidebar.after';
    case PageSubNavigationMobileMenuBefore = 'page.sub-navigation.mobile-menu.before';
    case PageSubNavigationMobileMenuAfter = 'page.sub-navigation.mobile-menu.after';
    case ResourcePagesListRecordsTabsStart = 'resource.pages.list-records.tabs.start';
    case ResourcePagesListRecordsTabsEnd = 'resource.pages.list-records.tabs.end';
    case ResourceTabsStart = 'resource.tabs.start';
    case ResourceTabsEnd = 'resource.tabs.end';
    case BodyStart = 'body.start';
    case BodyEnd = 'body.end';
    case LayoutStart = 'layout.start';
    case LayoutEnd = 'layout.end';
    case SimpleLayoutStart = 'simple-layout.start';
    case SimpleLayoutEnd = 'simple-layout.end';
    case ContentBefore = 'content.before';
    case ContentAfter = 'content.after';
    case ContentStart = 'content.start';
    case ContentEnd = 'content.end';
    case Footer = 'footer';
    case SidebarStart = 'sidebar.start';
    case SidebarLogoBefore = 'sidebar.logo.before';
    case SidebarLogoAfter = 'sidebar.logo.after';
    case SidebarNavStart = 'sidebar.nav.start';
    case SidebarNavEnd = 'sidebar.nav.end';
    case SidebarFooter = 'sidebar.footer';
    case TopbarBefore = 'topbar.before';
    case TopbarAfter = 'topbar.after';
    case TopbarStart = 'topbar.start';
    case TopbarEnd = 'topbar.end';
    case TopbarLogoBefore = 'topbar.logo.before';
    case TopbarLogoAfter = 'topbar.logo.after';
    case UserMenuBefore = 'user-menu.before';
    case UserMenuAfter = 'user-menu.after';
    case UserMenuProfileBefore = 'user-menu.profile.before';
    case UserMenuProfileAfter = 'user-menu.profile.after';
    case GlobalSearchBefore = 'global-search.before';
    case GlobalSearchAfter = 'global-search.after';
    case GlobalSearchStart = 'global-search.start';
    case GlobalSearchEnd = 'global-search.end';

    /** The hooks the shell draws, not the page: they travel as reserved regions named `hook-<point>`. */
    public const array CHROME = [
        self::BodyStart, self::BodyEnd, self::LayoutStart, self::LayoutEnd, self::SimpleLayoutStart, self::SimpleLayoutEnd,
        self::ContentBefore, self::ContentAfter, self::ContentStart, self::ContentEnd, self::Footer,
        self::SidebarStart, self::SidebarLogoBefore, self::SidebarLogoAfter, self::SidebarNavStart, self::SidebarNavEnd, self::SidebarFooter,
        self::TopbarBefore, self::TopbarAfter, self::TopbarStart, self::TopbarEnd, self::TopbarLogoBefore, self::TopbarLogoAfter,
        self::UserMenuBefore, self::UserMenuAfter, self::UserMenuProfileBefore, self::UserMenuProfileAfter,
        self::GlobalSearchBefore, self::GlobalSearchAfter, self::GlobalSearchStart, self::GlobalSearchEnd,
    ];

    /** The two points inside the user menu, which draw as menu items and so take actions only. */
    public function isMenuItems(): bool
    {
        return $this === self::UserMenuProfileBefore || $this === self::UserMenuProfileAfter;
    }

    public function isChrome(): bool
    {
        return in_array($this, self::CHROME, true);
    }

    /** The hook's region name's tail: `content.start` is `content-start`. */
    public function point(): string
    {
        return str_replace('.', '-', $this->value);
    }
}
