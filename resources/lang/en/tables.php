<?php

declare(strict_types=1);

return [
    'search' => 'Search',
    'filters' => 'Filters',
    'filter_any' => 'Any',
    'ternary_placeholder' => 'Any',
    'filters_apply' => 'Apply',
    'filters_reset' => 'Reset filters',
    'clear_filters' => 'Clear filters',
    'remove_filter' => 'Remove :label filter',
    'actions' => 'Actions',
    'boolean_true' => 'Yes',
    'boolean_false' => 'No',
    // The trashed filter's four strings (ADR-0080), word for word from v5's
    // own `filament-tables::table.filters.trashed` block at v5.8.1, because a
    // reader porting a screen should not have to notice a rewording.
    'trashed_label' => 'Deleted records',
    'trashed_with' => 'With deleted records',
    'trashed_only' => 'Only deleted records',
    'trashed_without' => 'Without deleted records',
    'saved_views' => 'Views',
    'saved_views_save' => 'Save current view',
    'saved_views_save_heading' => 'Save this view',
    'saved_views_save_label' => 'Name',
    'saved_views_save_confirm' => 'Save view',
    'saved_views_save_cancel' => 'Cancel',
    'saved_views_save_columns' => 'Include my column layout',
    'saved_views_delete' => 'Delete :label',
    'saved_views_shared' => 'Shared',
    'saved_views_default' => 'Default',
    'saved_views_modified' => 'Modified',
    'saved_views_clear' => 'Clear view',
    'saved_view_unresolved' => 'Parts of ":label" no longer apply and were skipped: :families.',
    'saved_view_unknown' => 'The view ":key" no longer exists, so nothing was applied.',
    'saved_view_family_sort' => 'sorting',
    'saved_view_family_group' => 'grouping',
    'saved_view_family_search' => 'search',
    'saved_view_family_column_search' => 'column search',
    'saved_view_family_filter' => 'filters',
    'saved_view_family_per_page' => 'page size',
    'saved_view_save_not_allowed' => 'You may not save a view on this table.',
    'saved_view_delete_not_allowed' => 'You may not delete this view.',
    'saved_view_unknown_boundary' => 'That view does not belong to this table.',
    'column_manager' => 'Columns',
    'column_manager_reset' => 'Reset to default',
    'toggle_column' => 'Toggle :label',
    'reorder_column' => 'Reorder :label',
    'reorder_grabbed' => 'Grabbed :label. Position :position of :total. Use arrow keys to move, space to drop, escape to cancel.',
    'reorder_moved' => 'Moved :label to position :position of :total.',
    'reorder_dropped' => 'Dropped :label at position :position of :total.',
    'reorder_cancelled' => 'Reordering cancelled. :label returned to position :position of :total.',
    'filtered_empty_heading' => 'No records match',
    'filtered_empty_description' => 'No records match your search or filters. Reset them to see every record.',
    'filtered_empty_reset' => 'Reset',
    'per_page' => 'Rows per page',
    'per_page_all' => 'All',
    'pagination_previous' => 'Previous page',
    'pagination_next' => 'Next page',
    'pagination_more' => 'More pages',
    'pagination_first' => 'First page',
    'pagination_last' => 'Last page',
    'pagination_summary' => 'Showing :first to :last of :total results',
    'empty_heading' => 'No records',
    'loading' => 'Loading...',
    'selected_count' => ':count selected',
    'clear_selection' => 'Clear selection',
    'select_row' => 'Select row',
    'select_page' => 'Select all on this page',
    'bulk_actions' => 'Bulk actions',
    'select_all_matching' => 'Select all :total',
    'all_selected' => 'All :total selected',
    // ADR-0071's maxSelectableRecords(), and the one place this member exceeds
    // v5 deliberately. At the cap a v5 reader gets a bare disabled checkbox:
    // there is no lang key for it anywhere in the Filament packages, no title
    // attribute anywhere in its 2650-line table view, and no tooltip, so the
    // control simply stops working and says nothing (v5.7.6, verified against
    // the real selection keys beside it). A control that stops working with no
    // explanation is the quietly-missing-control shape this project refuses, so
    // the disabled checkbox carries this as its accessible name instead.
    'selection_cap_reached' => 'Selection limit reached, :max maximum',
    // The ADR-0033 editable-cell chrome. edit_cell is the accessible name of
    // an editable control, interpolated client side with the column :label and
    // the row's :record identity, because a table of switches is unusable to a
    // screen reader when every switch is announced identically (C1). The two
    // refusal strings are server side only: they are the ADR-0033 D2 security
    // messages, never emitted on the wire.
    'edit_cell' => ':label for :record',
    'edit_saving' => 'Saving',
    'edit_failed' => 'Could not save :label',
    // The 419 message (ADR-0033 amendment, 2026-07-25). An expired session is
    // not a rejected value: the edit never reached the application, so there
    // is nothing to correct and repeating it cannot help. This stays
    // table-scoped while the shared oriel.errors pair (ADR-0035 Part B) serves
    // the other two non-visit calls; the wording is the same, and Part B
    // records the residue.
    'edit_expired' => 'Your session has expired. Reload the page and try again.',
    // The per-row option states (ADR-0061 V1). A lazy cell has no list until it
    // fetches one, and a per-row list can be empty for one row while its
    // neighbour has choices, so both states need a word rather than an empty
    // dropdown that reads as broken. Emitted only for a select whose options
    // resolve per row.
    'edit_options_loading' => 'Loading…',
    'edit_options_empty' => 'No options',
    // The ADR-0034 footer summary region. summary names the region itself; the
    // two headings label the rows and are resolved server side onto the wire,
    // since which rows exist is a server decision (page row only when the
    // filtered set spans more than one page).
    // The ADR-0034 C1b clipboard chrome, riding a copyable() column. copy is the
    // swatch trigger's accessible name (interpolated client side with the
    // swatch's own :label, since a table of swatches is unusable when every copy
    // control announces identically); copy_failed is the honest report when the
    // clipboard is unavailable, which on plain http it always is.
    'copy' => 'Copy :label',
    'copy_failed' => 'Could not copy to the clipboard.',
    'summary' => 'Summary',
    'summary_page' => 'This page',
    'summary_total' => 'Total',
    // ADR-0097 D3: a per-group summary row's heading, v5's own wording, with
    // the group's finished title (its label prefix included) as :group.
    'summary_group' => ':group summary',
    // Columns-layout mode (ADR-0034 L1). The sort control is the whole sort
    // affordance in this mode, because the header that normally carries it does
    // not exist: v5 renders exactly this pair of selects in its content header,
    // entangled to the same sort state the header would write. sort_none is the
    // empty option, meaning the table's own default order rather than "no
    // order at all".
    'sort_by' => 'Sort by',
    'sort_none' => 'Default order',
    'sort_direction' => 'Direction',
    'sort_ascending' => 'Ascending',
    'sort_descending' => 'Descending',
    // Record grouping (ADR-0058). The trigger's accessible name, then the two
    // controls inside its dropdown, which reuse the sort direction strings above
    // rather than duplicating them: a direction means the same thing in both.
    // group_none is the empty option, meaning ungrouped, and it has to exist as a
    // real choice or a table with a defaultGroup() could never be turned off.
    'group' => 'Group',
    'group_by' => 'Group by',
    'group_none' => 'No grouping',
    // The header's title when the grouped value is null or empty. A record with
    // no owner is a real group rather than an error, and "Owner: " with nothing
    // after it is what v5 renders for it.
    'group_blank' => 'None',
    // The collapse affordance, interpolated client side with the group's own
    // title, since a page of groups whose toggles all announce identically is
    // unusable. One string for both directions: the button carries aria-expanded,
    // which is what states which way it goes.
    'group_collapse' => 'Toggle :title',
    // Appended to a header whose run carries over from the previous page
    // (ADR-0058 D2). v5 re-emits the header with nothing marking it, so a
    // continued group reads exactly like a new one.
    'group_continued' => ':title (continued)',
    // The per-group selection checkbox, page scoped (ADR-0058 D6).
    'group_select' => 'Select all in :title',
    // The per-row disclosure for a collapsible layout container. One string
    // rather than an expand/collapse pair: the control is a real button
    // carrying aria-expanded, which is what announces the state, and a label
    // that also flips would say it twice and disagree on the frame between.
    'toggle_row_details' => 'Details',
    'edit_column_not_editable' => 'The column ":column" is not editable.',
    'edit_value_not_allowed' => 'That value is not one of the available options.',
    // Record reordering (ADR-0055 D4/D5/D6). RECORD-SCOPED KEYS OF THEIR OWN,
    // deliberately not the reorder_* pair above, which belongs to the ADR-0025
    // COLUMN reorder. Two things differ and both are load bearing for a screen
    // reader: the column copy says "use arrow keys to move" about a left/right
    // run where a row moves up and down, and :label there is a column heading
    // where here it is a row identity. One key serving both surfaces could not be
    // reworded for either without changing the other.
    'reorder_records' => 'Reorder rows',
    'reorder_records_done' => 'Done reordering',
    'reorder_record' => 'Reorder :label',
    // The single-pointer, non-drag path (WCAG 2.2 SC 2.5.7, elected at the V3
    // checkpoint). A keyboard equivalent does NOT satisfy 2.5.7 on its own: it
    // asks for a path operable by one pointer without dragging, which is what
    // these two controls are.
    'reorder_record_up' => 'Move :label up',
    'reorder_record_down' => 'Move :label down',
    'reorder_record_grabbed' => 'Grabbed :label. Row :position of :total. Use the up and down arrow keys to move, space to drop, escape to cancel.',
    'reorder_record_moved' => 'Moved :label to row :position of :total.',
    'reorder_record_dropped' => 'Dropped :label at row :position of :total.',
    'reorder_record_cancelled' => 'Reordering cancelled. :label returned to row :position of :total.',
    'reorder_record_saved' => 'Order saved.',
    'reorder_record_failed' => 'Could not save the new order.',
    // Server side only, the ADR-0055 D4 boundary messages, never emitted on the
    // wire. Each names a refusal that rejects the WHOLE claim.
    'reorder_not_reorderable' => 'This table cannot be reordered.',
    'reorder_empty' => 'A reorder needs the list of row keys in their new order.',
    'reorder_duplicate' => 'That new order names the same row more than once.',
    'reorder_out_of_scope' => 'That new order names a row this table does not currently show.',
];
