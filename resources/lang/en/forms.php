<?php

declare(strict_types=1);

return [
    'submit' => 'Submit',
    'save_not_allowed' => 'You are not allowed to save this.',
    'save_field_not_writable' => 'This form does not accept a value for :field.',
    'boolean_true' => 'Yes',
    'boolean_false' => 'No',
    'tag_remove' => 'Remove :label',
    'select_search_prompt' => 'Start typing to search…',
    'select_loading' => 'Loading…',
    'select_no_results' => 'No results found',
    'select_no_options' => 'No options',
    'create_option_label' => 'Create',
    'create_option_heading' => 'Create',
    // v5's own string for the second submit, at
    // packages/forms/resources/lang/en/components.php.
    'create_another_option_label' => 'Create & create another',
    // The edit modal's label, heading and submit word, following v5's own
    // filament-forms::components.select.actions.edit_option keys: the affordance and
    // the heading say "Edit" and the submit says "Save", which is the one place this
    // pair differs from the create modal, where all three are the same word.
    'edit_option_label' => 'Edit',
    'edit_option_heading' => 'Edit',
    'edit_option_submit' => 'Save',
    // v5's own strings for the modal table select's action and its submit.
    'modal_table_select_label' => 'Select',
    'modal_table_select_submit' => 'Select',
    'tag_suggestions' => 'Suggestions',
    'tag_no_suggestions' => 'No matching suggestions',
    'key_value_key' => 'Key',
    'key_value_value' => 'Value',
    'key_value_add' => 'Add row',
    'key_value_remove' => 'Remove row',
    'key_value_reorder' => 'Reorder row',
    'key_value_duplicate' => 'Keys must be unique.',

    // Only two keys rather than four. v5's own filament-forms::components.checkbox_list block
    // declares nothing but these two action labels, because its search chrome falls back to the
    // select's keys: getSearchPrompt() and getNoSearchResultsMessage() resolve
    // `components.select.search_prompt` and `components.select.no_search_results_message`
    // (`packages/forms/src/Components/Concerns/CanBeSearchable.php:89,94`). The searchable
    // checkbox list therefore reuses `select_search_prompt` and `select_no_results` here, exactly
    // as v5 reuses its own.
    'checkbox_list_select_all' => 'Select all',
    'checkbox_list_deselect_all' => 'Deselect all',

    // Past v5, which names every handle of a range slider with the field's one label. Joined to
    // that label, so a handle reads "Price, 1 of 2".
    'slider_handle' => ':position of :count',

    'builder_add' => 'Add block',
    // Past v5, which names every between-slot with one shared string and
    // leaves DOM order to disambiguate N identical controls.
    'builder_add_between' => 'Add a block after block :position',
    'builder_add_first' => 'No blocks yet.',
    'builder_item_position' => 'Block :position',
    'builder_removed_item' => 'Block :position was removed after it failed validation.',
    'builder_remove' => 'Remove block :position',
    'builder_reorder' => 'Reorder block :position',
    'builder_move_up' => 'Move block :position up',
    'builder_move_down' => 'Move block :position down',
    'builder_clone' => 'Duplicate block :position',
    'builder_collapse' => 'Collapse block :position',
    'builder_expand' => 'Expand block :position',
    'builder_picker_label' => 'Choose a block type',
    'builder_search_prompt' => 'Search blocks',
    'builder_no_search_results' => 'No blocks match your search.',
    'builder_unknown_block' => 'This block type (:type) is no longer available, and its content is kept as it was saved.',

    // The relationship repeater's boundary refusals. Each names what the submission was wrong
    // about and nothing about the relation's contents, so a prober learns no more than an author
    // does.
    'relationship_items_missing' => 'This field needs its list of items.',
    'relationship_item_shape' => 'This item was not sent as a set of fields.',
    'relationship_item_key' => 'This item claims a record in a form the server cannot read.',
    'relationship_duplicate_claim' => 'Two items claim the same record.',
    'relationship_out_of_scope' => 'An item claims a record this list does not hold.',
    'relationship_not_addable' => 'Items cannot be added to this list.',
    'relationship_not_deletable' => 'Items cannot be removed from this list.',

    // The form level notice for an error the renderer can place on no field. It names the failure
    // and says where the reader should stop looking, because the messages beneath it are the
    // server's own and they name a field that is not on the page; without that sentence a reader
    // hunts for it. It invents no label of its own: the only words about the field are the ones
    // the server already wrote.
    'orphan_errors' => 'This form could not be saved, and the problem below is not shown beside any field on this page.',
    'repeater_add' => 'Add item',
    'repeater_add_first' => 'No items yet.',
    'repeater_item_position' => 'Item :position',
    'repeater_removed_item' => 'Row :position was removed after it failed validation.',
    'repeater_remove' => 'Remove item :position',
    'repeater_reorder' => 'Reorder item :position',
    'repeater_move_up' => 'Move item :position up',
    'repeater_move_down' => 'Move item :position down',
    'repeater_clone' => 'Duplicate item :position',
    'repeater_collapse' => 'Collapse item :position',
    'repeater_expand' => 'Expand item :position',
    'repeater_reorder_column' => 'Reorder',
    'repeater_actions_column' => 'Actions',
    'tab_has_errors' => 'Contains errors',
    'step_has_errors' => 'Contains errors',
    'wizard_next' => 'Next',
    'wizard_previous' => 'Back',
    'wizard_cancel' => 'Cancel',
    'morph_to_select_key' => 'Record',
    'wizard_step_progress' => 'Step :current of :total',
    'wizard_unavailable' => 'That step could not be checked just now. Try again.',
    'file_upload_browse' => 'Choose a file',
    'file_upload_drop' => 'or drop it here',
    'file_upload_remove' => 'Remove :name',
    'file_upload_uploading' => 'Uploading :name',
    'file_upload_cancel' => 'Cancel upload of :name',
    'file_upload_failed' => 'That file could not be uploaded. Try again.',
    'file_upload_too_large' => 'That file is larger than :max.',
    'file_upload_wrong_type' => 'That file type is not accepted.',
    'file_upload_too_many' => 'You can attach at most :max files.',

    'markdown_write' => 'Write',
    'markdown_preview' => 'Preview',
    'markdown_preview_empty' => 'Nothing to preview yet.',
    'markdown_preview_failed' => 'That preview could not be rendered. Try again.',
    'markdown_preview_unavailable' => 'This editor has no preview endpoint.',
    'markdown_attachments_unavailable' => 'This editor does not accept attachments.',
    'markdown_attachment_missing' => 'No file was attached.',
    'markdown_attachment_failed' => 'That attachment could not be uploaded. Try again.',
    'markdown_attaching' => 'Attaching :name',
    'markdown_toolbar' => 'Formatting',
    'markdown_bold' => 'Bold',
    'markdown_italic' => 'Italic',
    'markdown_strike' => 'Strikethrough',
    'markdown_link' => 'Link',
    'markdown_heading' => 'Heading',
    'markdown_blockquote' => 'Quote',
    'markdown_codeBlock' => 'Code block',
    'markdown_bulletList' => 'Bulleted list',
    'markdown_orderedList' => 'Numbered list',
    'markdown_table' => 'Table',
    'markdown_attachFiles' => 'Attach a file',
    'markdown_undo' => 'Undo',
    'markdown_redo' => 'Redo',

    'rich_attachments_unavailable' => 'This editor does not accept attachments.',
    'rich_attachment_missing' => 'No file was attached.',
    'rich_attachment_failed' => 'That attachment could not be uploaded. Try again.',
    'rich_attaching' => 'Attaching :name',
    'rich_toolbar' => 'Formatting',
    'rich_tableToolbar' => 'Table',
    'rich_bold' => 'Bold',
    'rich_italic' => 'Italic',
    'rich_underline' => 'Underline',
    'rich_strike' => 'Strikethrough',
    'rich_subscript' => 'Subscript',
    'rich_superscript' => 'Superscript',
    'rich_code' => 'Inline code',
    'rich_link' => 'Link',
    'rich_h1' => 'Heading 1',
    'rich_h2' => 'Heading 2',
    'rich_h3' => 'Heading 3',
    'rich_paragraph' => 'Paragraph',
    'rich_alignStart' => 'Align left',
    'rich_alignCenter' => 'Align centre',
    'rich_alignEnd' => 'Align right',
    'rich_alignJustify' => 'Justify',
    'rich_blockquote' => 'Quote',
    'rich_codeBlock' => 'Code block',
    'rich_bulletList' => 'Bulleted list',
    'rich_orderedList' => 'Numbered list',
    'rich_horizontalRule' => 'Divider',
    'rich_table' => 'Table',
    'rich_attachFiles' => 'Attach a file',
    'rich_clearFormatting' => 'Clear formatting',
    'rich_undo' => 'Undo',
    'rich_redo' => 'Redo',
    'rich_tableAddColumnBefore' => 'Insert column before',
    'rich_tableAddColumnAfter' => 'Insert column after',
    'rich_tableDeleteColumn' => 'Delete column',
    'rich_tableAddRowBefore' => 'Insert row above',
    'rich_tableAddRowAfter' => 'Insert row below',
    'rich_tableDeleteRow' => 'Delete row',
    'rich_tableMergeCells' => 'Merge cells',
    'rich_tableSplitCell' => 'Split cell',
    'rich_tableToggleHeaderRow' => 'Toggle header row',
    'rich_tableToggleHeaderCell' => 'Toggle header cell',
    'rich_tableDelete' => 'Delete table',
    'rich_mergeTags' => 'Merge tags',
    'rich_closePanel' => 'Close panel',
    'rich_noMergeTagSearchResults' => 'No merge tag results.',
];
