<?php

declare(strict_types=1);

namespace Oriel\Oriel\Search;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;

/**
 * Registers the global search endpoint (ADR-0052 D1/D3).
 *
 * The application calls this from a routes file, inside whatever middleware
 * group should own it, which is the ADR-0037 precedent: the app owns the route,
 * Oriel owns the machinery. That split is also what keeps the registry a
 * manifest rather than a Panel, since nothing here claims a URL namespace and
 * the caller chooses both the path and the guard.
 *
 * Registration must run when `route:cache` does, which a routes file satisfies
 * and a provider boot does not.
 */
final class OrielSearch
{
    public const ROUTE_NAME = 'oriel.search';

    public static function routes(string $path = 'oriel/search'): Route
    {
        return RouteFacade::get($path, GlobalSearchController::class)->name(self::ROUTE_NAME);
    }
}
