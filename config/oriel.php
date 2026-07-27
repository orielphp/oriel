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
    'uploads' => [
        // Null falls back to filesystems.default. Name a disk here (or in the
        // host's published copy of this file) to park temporaries elsewhere.
        'disk' => null,
        'directory' => 'oriel-tmp',
        'ttl' => 60,
    ],
];
