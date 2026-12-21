<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support;

use Oriel\Oriel\Schema\Enums\TableRegion;

/**
 * The table hooks the server can serve, each named after v5's `TablesRenderHook` constant and each
 * a named slot of the table node: ADR-0150's four regions, and the control points around the
 * header, the toolbar and its controls and the selection indicator, whose slot the renderer draws
 * beside its control.
 */
enum TablesRenderHook: string
{
    case ContentBefore = 'table.content.before';
    case ContentAfter = 'table.content.after';
    case ToolbarStart = 'table.toolbar.start';
    case ToolbarEnd = 'table.toolbar.end';
    case HeaderBefore = 'table.header.before';
    case HeaderAfter = 'table.header.after';
    case ToolbarBefore = 'table.toolbar.before';
    case ToolbarAfter = 'table.toolbar.after';
    case ToolbarSearchBefore = 'table.toolbar.search.before';
    case ToolbarSearchAfter = 'table.toolbar.search.after';
    case ToolbarReorderTriggerBefore = 'table.toolbar.reorder-trigger.before';
    case ToolbarReorderTriggerAfter = 'table.toolbar.reorder-trigger.after';
    case ToolbarGroupingSelectorBefore = 'table.toolbar.grouping-selector.before';
    case ToolbarGroupingSelectorAfter = 'table.toolbar.grouping-selector.after';
    case ToolbarColumnManagerTriggerBefore = 'table.toolbar.column-manager-trigger.before';
    case ToolbarColumnManagerTriggerAfter = 'table.toolbar.column-manager-trigger.after';
    case SelectionIndicatorActionsBefore = 'table.selection-indicator.actions.before';
    case SelectionIndicatorActionsAfter = 'table.selection-indicator.actions.after';

    /** The slot name the table node carries the hook's nodes under. */
    public function slot(): string
    {
        return match ($this) {
            self::ContentBefore => TableRegion::AboveContent->value,
            self::ContentAfter => TableRegion::BelowContent->value,
            self::ToolbarStart => TableRegion::ToolbarStart->value,
            self::ToolbarEnd => TableRegion::ToolbarEnd->value,
            self::HeaderBefore => 'header-before',
            self::HeaderAfter => 'header-after',
            self::ToolbarBefore => 'toolbar-before',
            self::ToolbarAfter => 'toolbar-after',
            self::ToolbarSearchBefore => 'search-before',
            self::ToolbarSearchAfter => 'search-after',
            self::ToolbarReorderTriggerBefore => 'reorder-before',
            self::ToolbarReorderTriggerAfter => 'reorder-after',
            self::ToolbarGroupingSelectorBefore => 'grouping-before',
            self::ToolbarGroupingSelectorAfter => 'grouping-after',
            self::ToolbarColumnManagerTriggerBefore => 'column-manager-before',
            self::ToolbarColumnManagerTriggerAfter => 'column-manager-after',
            self::SelectionIndicatorActionsBefore => 'selection-actions-before',
            self::SelectionIndicatorActionsAfter => 'selection-actions-after',
        };
    }
}
