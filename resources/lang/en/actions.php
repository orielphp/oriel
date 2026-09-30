<?php

declare(strict_types=1);

return [
    'confirm_heading' => 'Are you sure?',
    'confirm_submit' => 'Confirm',
    'confirm_cancel' => 'Cancel',
    'open_menu' => 'Open menu',
    // The soft-delete family, word for word from v5's own `filament-actions::restore`,
    // `::force-delete` and `::delete` files at v5.8.1, singular and plural alike.
    'restore' => 'Restore',
    'restore_selected' => 'Restore selected',
    'force_delete' => 'Force delete',
    'force_delete_selected' => 'Force delete selected',
    'delete' => 'Delete',
    'replicate' => 'Replicate',
    'delete_selected' => 'Delete selected',
    // ADR-0113: a nested action's request judged its parent invalid, and the errors are painted
    // on the parent's own fields behind it.
    'parent_needs_attention' => 'The form behind this one needs attention.',
    'parent_chain_malformed' => 'This request described its open forms in a shape that could not be read.',
    // ADR-0119: an item action's request did not name one of its field's rows.
    'item_malformed' => 'This request did not name an item of the list it came from.',
    'item_not_addable' => 'This list takes no new items, so this action cannot add one.',
    'item_not_deletable' => 'This list keeps its items, so this action cannot remove one.',
    'arguments_refused' => 'This request carried arguments the page did not issue for this action.',
];
