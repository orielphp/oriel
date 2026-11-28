<?php

declare(strict_types=1);

return [
    'create' => 'New :label',
    'create_title' => 'Create :label',
    'edit_title' => 'Edit :label',
    'view_title' => 'View :label',
    'edit' => 'Edit',
    'view' => 'View',
    'sub_navigation' => 'Record pages',
    'manage_related_title' => 'Manage :label :relationship',
    'create_submit' => 'Create',
    'create_another' => 'Create & create another',
    'save_submit' => 'Save changes',
    'created' => 'Created',
    'saved' => 'Saved',
    'deleted' => 'Deleted',
    // v5's delete modal headings; :label is the model label, singular and plural.
    'delete_title' => 'Delete :label',
    'delete_selected_title' => 'Delete selected :label',
    // Keyed beside the existing 'deleted' key; v5 words these on the action rather than the page.
    'restored' => 'Restored',
    'force_deleted' => 'Deleted permanently',
    'bulk_deleted' => 'Deleted :count records',
    'bulk_deleted_noun' => 'Deleted :count :noun',
    'empty_noun' => 'No :plural',
    // Three titles rather than two, as v5 does: a partial outcome that does not say how partial is
    // barely better than a bare success.
    'bulk_processed' => 'Processed :count records',
    'bulk_processed_partial' => 'Processed :count of :total records',
    'bulk_processed_none' => 'None of the :total records could be processed',

    // The relation-manager attach/detach and associate/dissociate families, in v5's wording;
    // :label is the related model's label.
    'record' => 'Record',
    'attach' => 'Attach',
    'attach_title' => 'Attach :label',
    'attach_submit' => 'Attach',
    'attach_another' => 'Attach & attach another',
    'attached' => 'Attached',
    'detach' => 'Detach',
    'detach_title' => 'Detach :label',
    'detach_selected' => 'Detach selected',
    'detach_selected_title' => 'Detach selected :label',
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
    'dissociate_selected_title' => 'Dissociate selected :label',
    'dissociated' => 'Dissociated',
    'bulk_dissociated' => 'Dissociated :count records',
    'bulk_dissociated_noun' => 'Dissociated :count :noun',

    // v5's page crumbs, last in a resource page's breadcrumb trail.
    'breadcrumb_list' => 'List',
    'breadcrumb_create' => 'Create',
    'breadcrumb_edit' => 'Edit',
    'breadcrumb_view' => 'View',
];
