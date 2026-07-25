<?php

declare(strict_types=1);

return [
    // The toast container's accessible name (ADR-0035 N4b). The reference toast
    // library keeps its container out of the tab order and appends the hotkey
    // that reaches it, so this string is announced with that hint after it and
    // has to be translatable like any other piece of chrome (ADR-0014).
    'container' => 'Notifications',

    // The ADR-0035 Part B failure vocabulary: one contract, three surfaces. A
    // non-visit call (a modal's prefill fetch, an async options fetch, an inline
    // cell edit) that comes back 401 or 419 has not been rejected, it has not
    // been seen, and nothing but a reload fixes that; a 429 was refused for
    // asking too often, and only waiting fixes that.
    'expired' => 'Your session has expired. Reload the page and try again.',
    'throttled' => 'Too many requests. Wait a moment and try again.',
];
