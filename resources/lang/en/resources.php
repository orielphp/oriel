<?php

declare(strict_types=1);

return [
    'create' => 'New :label',
    'create_title' => 'Create :label',
    'edit_title' => 'Edit :label',
    'view_title' => 'View :label',
    'edit' => 'Edit',
    'create_submit' => 'Create',
    'save_submit' => 'Save changes',
    'created' => 'Created',
    'saved' => 'Saved',
    'deleted' => 'Deleted',
    'bulk_deleted' => 'Deleted :count records',

    // The relation-manager attach/detach and associate/dissociate families
    // (ADR-0047). The v5 wording, with :label the related model's label.
    'record' => 'Record',
    'attach' => 'Attach',
    'attach_title' => 'Attach :label',
    'attach_submit' => 'Attach',
    'attached' => 'Attached',
    'detach' => 'Detach',
    'detach_title' => 'Detach :label',
    'detach_selected' => 'Detach selected',
    'detached' => 'Detached',
    'bulk_detached' => 'Detached :count records',
    'associate' => 'Associate',
    'associate_title' => 'Associate :label',
    'associate_submit' => 'Associate',
    'associated' => 'Associated',
    'dissociate' => 'Dissociate',
    'dissociate_title' => 'Dissociate :label',
    'dissociate_selected' => 'Dissociate selected',
    'dissociated' => 'Dissociated',
    'bulk_dissociated' => 'Dissociated :count records',

    // Record-to-record navigation inside the table's filtered, ordered set
    // (ADR-0075). The position string travels as a template and the renderer
    // substitutes, which is how every other interpolating chrome string on this
    // wire works.
    'navigation_label' => 'Record navigation',
    'navigation_previous' => 'Previous record',
    'navigation_next' => 'Next record',
    'navigation_position' => ':position of :total',
    'navigation_stale' => 'This record is no longer in the list you came from.',
];
