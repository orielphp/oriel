<?php

declare(strict_types=1);

return [
    // A deferred region's states. All three ride the translations bag rather than being painted
    // into the renderer in English, and they ride it unconditionally, so the wire's shape never
    // depends on the request's language or on which state the region happens to be in.
    //
    // `loading` is the accessible busy state's own text. It is the only content a skeleton has:
    // the bars are decorative, so without this a reader using assistive technology is told nothing
    // at all while the region is in flight.
    'loading' => 'Loading…',

    // The failure state, which only a load-triggered region can reach: a visible-triggered one
    // rides Inertia::optional(), which is not Rescuable, so its failure is Inertia's own
    // page-level dialog.
    'failed' => 'This section could not be loaded.',
    'retry' => 'Try again',
];
