<?php

declare(strict_types=1);

return [
    // The toast container's accessible name. The toast library appends the hotkey that reaches the
    // container, so this string is announced with that hint after it.
    'container' => 'Notifications',

    // The failure vocabulary: one contract, three surfaces. A non-visit call (a modal's prefill
    // fetch, an async options fetch, an inline cell edit) that comes back 401 or 419 was never seen
    // by the application, and only a reload fixes that; a 429 was refused for asking too often, and
    // only waiting fixes that.
    'expired' => 'Your session has expired. Reload the page and try again.',
    'throttled' => 'Too many requests. Wait a moment and try again.',
    // A 403 is the application looking at who is asking and refusing, as the non-navigating save's
    // per-record authorization check does. A refusal needs saying because nothing else on the page
    // says it: the value simply goes back to what it was.
    'forbidden' => 'You are not allowed to make that change.',
    // A write the application answered with a 4xx that is no refusal, no expiry, no throttle and no
    // validation (a 404, a 409), which the surface would otherwise leave unexplained.
    'failed' => 'Could not save your changes.',
    // v5's rateLimit() toast (`filament-actions::notifications.throttled`), when an action Oriel runs is called too often.
    'throttled_title' => 'Too many attempts',
    'throttled_body' => 'Please try again in :seconds seconds.',
];
