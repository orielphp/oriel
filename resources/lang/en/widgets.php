<?php

declare(strict_types=1);

return [
    // These strings ride the translations bag, as every node's chrome does: the wire carries the
    // active locale's copy, resolved server-side.
    'chart_data_table' => 'View as data table',
    'chart_label' => 'Label',
    'chart_point' => 'Point',
    'chart_value' => 'Value',
    'chart_no_data' => 'No data',

    // The fallback head for a dataset that arrives without its own label. No
    // Oriel-built chart can reach it, because Chart::dataset() requires a label
    // and always serializes one; it covers a node assembled by something else.
    'chart_series' => 'Series :number',

    // AccountWidget, v5's filament-panels::widgets/account-widget strings.
    'account_welcome' => 'Welcome',
    'account_logout' => 'Sign out',

    // OrielInfoWidget, v5's filament-info-widget link labels.
    'info_documentation' => 'Documentation',
    'info_github' => 'GitHub',
];
