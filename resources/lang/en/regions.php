<?php

declare(strict_types=1);

return [
    // A deferred region's states. All three ride the translations bag unconditionally rather than
    // being painted into the renderer in English, so the wire's shape never depends on the
    // request's language or on which state the region is in.
    //
    // `loading` is the accessible busy state's own text. It is the only content a skeleton has: the
    // bars are decorative, so without this a reader using assistive technology is told nothing at
    // all while the region is in flight.
    'loading' => 'Loading…',

    // The failure state a region's contained failure draws, for both triggers: the page wraps a
    // visible-triggered region's optional prop in a Rescuable subclass, as a load-triggered one.
    'failed' => 'This section could not be loaded.',
    'retry' => 'Try again',
];
