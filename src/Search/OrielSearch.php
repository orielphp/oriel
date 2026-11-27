<?php

declare(strict_types=1);

namespace Oriel\Oriel\Search;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Oriel\Oriel\Http\SkipUnchangedSessionWrite;

/**
 * Registers the global search endpoint. The application calls this from a routes file inside
 * whatever middleware group should own it: the app owns the route and Oriel the machinery, so the
 * registry stays a manifest rather than a Panel, and the caller chooses both path and guard.
 * Registration must run when `route:cache` does, which a routes file satisfies and a provider boot
 * does not. A search is a background read, kept neutral to the session (ADR-0163 amendment 3).
 */
final class OrielSearch
{
    public const ROUTE_NAME = 'oriel.search';

    public static function routes(string $path = 'oriel/search'): Route
    {
        return RouteFacade::get($path, GlobalSearchController::class)->middleware(SkipUnchangedSessionWrite::class)->name(self::ROUTE_NAME);
    }
}
