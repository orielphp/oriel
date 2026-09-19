<?php

declare(strict_types=1);

return [
    // The callout's status announcement (ADR-0086). v5 renders it as a
    // visually hidden prefix on the heading, because the colour and the icon
    // that tell a sighted reader "this one is a warning" tell a screen-reader
    // user nothing at all.
    //
    // Only the four named statuses have a line here, and that is the design
    // rather than an omission: `status()` takes any string, and v5 drops the
    // label entirely for a status it has no translation for rather than
    // announcing a raw translation key. Oriel reaches the same place by
    // resolving the label server-side only for these four.
    'callout_status_danger' => 'Error',
    'callout_status_info' => 'Information',
    'callout_status_success' => 'Success',
    'callout_status_warning' => 'Warning',
];
