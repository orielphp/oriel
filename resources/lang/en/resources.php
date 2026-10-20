<?php

declare(strict_types=1);

return [
    'create' => 'New :label',
    'create_title' => 'Create :label',
    'edit_title' => 'Edit :label',
    'view_title' => 'View :label',
    'edit' => 'Edit',
    'create_submit' => 'Create',
    'create_another' => 'Create & create another',
    'save_submit' => 'Save changes',
    'created' => 'Created',
    'saved' => 'Saved',
    'deleted' => 'Deleted',
    // v5's delete modal headings; :label is the model label, singular and plural.
    'delete_title' => 'Delete :label',
    'delete_selected_title' => 'Delete selected :label',
    // v5 words these on the action rather than the page, in filament-actions::restore and
    // ::force-delete; the sense is the same and the placement follows Oriel's existing 'deleted'
    // key rather than v5's.
    'restored' => 'Restored',
    'force_deleted' => 'Deleted permanently',
    'bulk_deleted' => 'Deleted :count records',
    'bulk_deleted_noun' => 'Deleted :count :noun',
    'empty_noun' => 'No :plural',
    // Three titles rather than two, because v5 distinguishes 'none of them' from 'some of them' in
    // its own wording and a partial outcome that does not say how partial is barely better than a
    // bare success.
    'bulk_processed' => 'Processed :count records',
    'bulk_processed_partial' => 'Processed :count of :total records',
    'bulk_processed_none' => 'None of the :total records could be processed',

    // The relation-manager attach/detach and associate/dissociate families. The v5 wording, with
    // :label the related model's label.
    'record' => 'Record',
    'attach' => 'Attach',
    'attach_title' => 'Attach :label',
    'attach_submit' => 'Attach',
    'attach_another' => 'Attach & attach another',
    'attached' => 'Attached',
    'detach' => 'Detach',
    'detach_title' => 'Detach :label',
    'detach_selected' => 'Detach selected',
    'detached' => 'Detached',
    'bulk_detached' => 'Detached :count records',
    'bulk_detached_noun' => 'Detached :count :noun',
    'associate' => 'Associate',
    'associate_title' => 'Associate :label',
    'associate_submit' => 'Associate',
    'associate_another' => 'Associate & associate another',
    'associated' => 'Associated',
    'dissociate' => 'Dissociate',
    'dissociate_title' => 'Dissociate :label',
    'dissociate_selected' => 'Dissociate selected',
    'dissociated' => 'Dissociated',
    'bulk_dissociated' => 'Dissociated :count records',
    'bulk_dissociated_noun' => 'Dissociated :count :noun',

    // Record-to-record navigation inside the table's filtered, ordered set. The position string
    // travels as a template and the renderer substitutes, which is how every other interpolating
    // chrome string on this wire works.
    'navigation_label' => 'Record navigation',
    'navigation_previous' => 'Previous record',
    'navigation_next' => 'Next record',
    'navigation_position' => ':position of :total',
    'navigation_stale' => 'This record is no longer in the list you came from.',
];
