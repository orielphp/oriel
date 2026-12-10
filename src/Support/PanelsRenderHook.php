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
}
