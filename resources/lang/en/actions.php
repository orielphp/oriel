<?php

declare(strict_types=1);

return [
    // The heading of a confirmation whose action has no label; one with a label is headed by it.
    'confirm_heading' => 'Are you sure?',
    'confirm_description' => 'Are you sure you would like to do this?',
    'confirm_submit' => 'Confirm',
    'confirm_cancel' => 'Cancel',
    'open_menu' => 'Open menu',
    // The soft-delete family, word for word from v5.
    'restore' => 'Restore',
    'restore_selected' => 'Restore selected',
    'force_delete' => 'Force delete',
    'force_delete_selected' => 'Force delete selected',
    'delete' => 'Delete',
    'replicate' => 'Replicate',
    'replicated' => 'Replicated',
    'view' => 'View',
    'delete_selected' => 'Delete selected',
    // The record presets' confirmation headings, v5's, with the record's model label.
    'delete_title' => 'Delete :label',
    'force_delete_title' => 'Force delete :label',
    'replicate_title' => 'Replicate :label',
    'restore_title' => 'Restore :label',
    'force_delete_selected_title' => 'Force delete selected :label',
    'restore_selected_title' => 'Restore selected :label',
    // A nested action's request judged its parent invalid; the errors are painted on the parent's
    // own fields behind it.
    'parent_needs_attention' => 'The form behind this one needs attention.',
    'parent_chain_malformed' => 'This request described its open forms in a shape that could not be read.',
    // An item action's request did not name one of its field's rows.
    'item_malformed' => 'This request did not name an item of the list it came from.',
    'item_not_addable' => 'This list takes no new items, so this action cannot add one.',
    'item_not_deletable' => 'This list keeps its items, so this action cannot remove one.',
    // The presets' own notifications when Oriel runs them (ADR-0170), v5's words.
    'deleted' => 'Deleted',
    'deleted_partial' => 'Deleted :count of :total',
    'deleted_none' => 'Failed to delete',
    'restored' => 'Restored',
    'restored_partial' => 'Restored :count of :total',
    'restored_none' => 'Failed to restore',
    'delete_missing_authorization' => 'You don\'t have permission to delete :count.',
    'delete_missing_processing' => ':count could not be deleted.',
    'restore_missing_authorization' => 'You don\'t have permission to restore :count.',
    'restore_missing_processing' => ':count could not be restored.',
    'arguments_refused' => 'This request carried arguments the page did not issue for this action.',
];
