<?php

declare(strict_types=1);

return [
    'inertia' => [
        'page_component' => 'OrielPage',
    ],

    /*
     * Global search. Resources are discovered from `path` and `namespace`, which is the posture
     * Filament's own panel takes; a resource participates once it declares
     * getGloballySearchableAttributes(), so discovery finds candidates rather than conscripting
     * them.
     *
     * `resources` is the escape hatch, and it mirrors v5 having both discoverResources() and
     * resources([...]). Listing anything here short circuits discovery, so the searchable set
     * becomes exactly what the list says and is visible in this file. Every entry is validated at
     * read time: a class that is not an Oriel Resource is refused with a message naming it.
     *
     * The endpoint itself is not registered here. The application registers it with
     * OrielSearch::routes() from its own routes file, inside whatever middleware group should
     * guard it.
     */
    'search' => [
        'path' => app_path('Resources'),
        'namespace' => 'App\\Resources',
        'resources' => [],
    ],

    /*
     * Where a FileUpload parks bytes between the upload endpoint and the form
     * submit that claims them. The mint helper and the oriel:prune-uploads
     * command both read this block, so the two cannot disagree about where the
     * temporary store is or when a file in it is dead.
     *
     * Point `disk` at a non-public disk unless you want an unclaimed upload to
     * be world-readable for its whole TTL. `ttl` is minutes; a pending token
     * expires with the file it names.
     */
    'uploads' => [
        // Null falls back to filesystems.default. Name a disk here (or in the
        // host's published copy of this file) to park temporaries elsewhere.
        'disk' => null,
        'directory' => 'oriel-tmp',
        'ttl' => 60,
        // Minutes a private file's signed preview link stays valid. Null falls back to ttl.
        'preview_ttl' => null,
    ],

    /*
     * Where finished exports are written. Null falls back to filesystems.default; the public disk
     * is replaced by the local one, since files are downloaded through a signed route.
     */
    'exports' => [
        'disk' => null,
        // Days an export and its files are kept before `model:prune --model=` deletes them. Null keeps every export, as Filament does.
        'retention_days' => null,
    ],

    /*
     * The largest CSV an import accepts, in kilobytes. Filament's is Livewire's upload default.
     */
    'imports' => [
        'max_file_size' => 12288,
    ],
];
