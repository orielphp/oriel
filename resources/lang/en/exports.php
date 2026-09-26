<?php

declare(strict_types=1);

// v5's `filament-actions::export` strings, word for word.
return [
    'label' => 'Export :label',
    'modal' => [
        'heading' => 'Export :label',
        'columns' => 'Columns',
        'is_enabled' => ':column enabled',
        'label' => ':column label',
        'submit' => 'Export',
    ],
    'notifications' => [
        'completed' => [
            'title' => 'Export completed',
            'download_csv' => 'Download .csv',
            'download_xlsx' => 'Download .xlsx',
        ],
        'max_rows' => [
            'title' => 'Export is too large',
            'body' => 'You may not export more than 1 row at once.|You may not export more than :count rows at once.',
        ],
        'no_columns' => [
            'title' => 'No columns selected',
            'body' => 'Please select at least one column to export.',
        ],
        'started' => [
            'title' => 'Export started',
            'body' => 'Your export has begun and 1 row will be processed in the background. You will receive a notification with the download link when it is complete.|Your export has begun and :count rows will be processed in the background. You will receive a notification with the download link when it is complete.',
        ],
    ],
    'file_name' => 'export-:export_id-:model',
];
