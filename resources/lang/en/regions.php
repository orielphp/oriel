<?php

declare(strict_types=1);

return [
    // A deferred region's states (ADR-0070 D3). All three ride the ADR-0014 bag
    // rather than being painted into the renderer in English, and they ride it
    // unconditionally, so the wire's SHAPE never depends on the request's
    // language or on which state the region happens to be in.
    //
    // `loading` is the accessible busy state's own text. It is the only content
    // a skeleton has: the bars are decorative, so without this a reader using
    // assistive technology is told nothing at all while the region is in flight,
    // which is the defect BOTH references have (Filament v5 fixed its half
    // between 5.5.1 and 5.7.6; the live consumer's placeholder is unreachable
    // code with no busy state behind it).
    'loading' => 'Loading…',

    // The failure state, which only a load-triggered region can reach: a
    // visible-triggered one rides Inertia::optional(), which is not Rescuable,
    // so its failure is Inertia's own page-level dialog (ADR-0070 D4a).
    'failed' => 'This section could not be loaded.',
    'retry' => 'Try again',
];
