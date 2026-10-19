<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports;

use Closure;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Oriel\Oriel\Exports\Http\DownloadExport;
use Oriel\Oriel\Routing\RouteGroup;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The download route a finished export's notification links to. Register it in the routes file,
 * inside the middleware group that authenticates your readers:
 *
 *     OrielExports::routes();
 *
 * A table on your own page answers one more, by the export action's key, which `tableRoutes()`
 * registers.
 */
final class OrielExports
{
    public const string DOWNLOAD_ROUTE = 'oriel.exports.download';

    public static function routes(string $path = 'oriel/exports/{export}/download'): Route
    {
        return RouteFacade::get($path, DownloadExport::class)->name(self::DOWNLOAD_ROUTE);
    }

    /**
     * An export action's submit for a table on an application's own page, by the action's key
     * beneath `$uri`. It returns a group like Imports' so the two take middleware the same way. The
     * table is rebuilt per request, as the route of a resource's list table rebuilds its own.
     *
     * @param  Closure(Request): Table  $table
     */
    public static function tableRoutes(string $uri, Closure $table, ?string $name = null): RouteGroup
    {
        $routes = new RouteGroup([
            '' => RouteFacade::post(rtrim($uri, '/').'/{action}', fn (Request $request, string $action) => $table($request)->export($action, $request))
                ->withoutMiddleware(HandlePrecognitiveRequests::class),
        ]);

        return $name === null ? $routes : $routes->name($name);
    }
}
