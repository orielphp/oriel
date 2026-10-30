<?php

declare(strict_types=1);

return [
    // The callout's status announcement, a visually hidden prefix on the heading: the colour and the
    // icon that tell a sighted reader the status say nothing to a screen reader.
    //
    // Only the four named statuses have a line here, by design: `status()` takes any string, and a
    // status without a translation drops the label rather than announcing a raw translation key.
    // The label is resolved server-side only for these four.
    'callout_status_danger' => 'Error',
    'callout_status_info' => 'Information',
    'callout_status_success' => 'Success',
    'callout_status_warning' => 'Warning',
];
