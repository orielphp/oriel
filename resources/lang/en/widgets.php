<?php

declare(strict_types=1);

return [
    // The chart's long description (ADR-0059 D6). These six strings were painted
    // into the renderer in English until ADR-0061 Part 0b moved them onto the
    // ADR-0014 bag, which is the rule every other node's chrome already followed:
    // the wire carries the active locale's copy, resolved server-side.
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
