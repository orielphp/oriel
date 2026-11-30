<?php

declare(strict_types=1);

return [
    'inertia' => [
        'page_component' => 'OrielPage',
        // A SimplePage's component: the host draws it without the shell.
        'simple_page_component' => 'OrielSimplePage',
    ],

    /*
     * Global search. Resources are discovered from `path` and `namespace`; a resource participates
     * once it declares getGloballySearchableAttributes(), so discovery finds candidates rather than
     * conscripting them.
     *
     * `resources` is the escape hatch, as v5 has both discoverResources() and resources([...]).
     * Listing anything here short circuits discovery, so the searchable set is exactly the list.
     * Every entry is validated at read time: a class that is not an Oriel Resource is refused with
     * a message naming it.
     *
     * The endpoint itself is not registered here. The application registers it with
     * OrielSearch::routes() from its own routes file, inside whatever middleware group should guard
     * it.
     *
     * The same list feeds the navigation OrielNavigation::share() sends, every resource, searchable
     * or not, with registered routes. A listed resource whose routes were never registered throws
     * when the navigation is built.
     */
    'search' => [
        'path' => app_path('Resources'),
        'namespace' => 'App\\Resources',
        'resources' => [],
    ],

    /*
     * Navigation. A page is found by scanning the route table for a GET route with no required
     * parameter whose controller is the page, and is listed once it declares $navigationLabel,
     * $navigationIcon, $navigationGroup or $navigationSort.
     *
     * `pages` is the escape hatch, as v5 has both discoverPages() and pages([...]). Listing anything
     * here replaces the scan, so the listed pages are exactly the list, with or without a static.
     * Every entry must be a Page bound by such a route, or the navigation throws naming it.
     */
    'navigation' => [
        'pages' => [],
    ],

    /*
     * The directory oriel:cache-components (run by optimize) writes the discovered resources and
     * routed pages to, read in place of both scans while the file exists. Null is
     * bootstrap/cache/oriel.
     */
    'cache_path' => null,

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
        // Null falls back to filesystems.default.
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
        // Days an export and its files are kept before `model:prune --model=` deletes them. Null
        // keeps every export.
        'retention_days' => null,
    ],

    /* The largest CSV an import accepts, in kilobytes. */
    'imports' => [
        'max_file_size' => 12288,
    ],
];
