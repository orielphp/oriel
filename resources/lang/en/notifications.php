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
    // ADR-0068 adds the fourth: a 403 is the application looking at who is asking
    // and refusing. It was inside `fatal` (and therefore silent) until a surface
    // existed that produces one on purpose, which the non-navigating save's
    // per-record authorization check does. A refusal needs saying because nothing
    // else on the page says it: the value simply goes back to what it was.
    'forbidden' => 'You are not allowed to make that change.',
];
