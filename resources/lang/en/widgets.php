<?php

declare(strict_types=1);

return [
    // The chart's long description. These strings ride the translations bag, the rule every node's
    // chrome follows: the wire carries the active locale's copy, resolved server-side.
    'chart_data_table' => 'View as data table',
    'chart_label' => 'Label',
    'chart_point' => 'Point',
    'chart_value' => 'Value',
    'chart_no_data' => 'No data',

    // The fallback head for a dataset that arrives without its own label. No
    // Oriel-built chart can reach it, because Chart::dataset() requires a label
    // and always serializes one; it covers a node assembled by something else.
    'chart_series' => 'Series :number',
];
