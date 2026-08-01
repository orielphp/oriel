<?php

declare(strict_types=1);

// config for Oriel/Oriel
return [
    'inertia' => [
        'page_component' => 'OrielPage',
    ],

    /*
     * Where a FileUpload parks bytes between the upload endpoint and the form
     * submit that claims them (ADR-0042 U5c). The mint helper and the
     * oriel:prune-uploads command both read this block, so the two cannot
     * disagree about where the temporary store is or when a file in it is dead.
     *
     * `disk` falls back to filesystems.default. Point it at a NON-PUBLIC disk
     * unless you want an unclaimed upload to be world-readable for its whole
     * TTL. `ttl` is minutes; a pending token expires with the file it names.
     */
    /*
     * Global search (ADR-0052 D1). Resources are DISCOVERED from `path` and
     * `namespace`, which is the posture Filament's own panel takes; a resource
     * participates once it declares getGloballySearchableAttributes(), so
     * discovery finds candidates rather than conscripting them.
     *
     * `resources` is the escape hatch, and it mirrors v5 having both
     * discoverResources() and resources([...]). Listing anything here SHORT
     * CIRCUITS discovery, so the searchable set becomes exactly what the list
     * says and is visible in this file. Every entry is validated at read time:
     * a class that is not an Oriel Resource is refused with a message naming it.
     *
     * The endpoint itself is NOT registered here. The application registers it
     * with OrielSearch::routes() from its own routes file, inside whatever
     * middleware group should guard it.
     */
    'search' => [
        'path' => app_path('Resources'),
        'namespace' => 'App\\Resources',
        'resources' => [],
    ],

    'uploads' => [
        // Null falls back to filesystems.default. Name a disk here (or in the
        // host's published copy of this file) to park temporaries elsewhere.
        'disk' => null,
        'directory' => 'oriel-tmp',
        'ttl' => 60,
    ],
];
