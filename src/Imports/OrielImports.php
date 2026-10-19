<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports;

use Closure;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Oriel\Oriel\Imports\Http\DownloadImportFailureCsv;
use Oriel\Oriel\Routing\RouteGroup;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The download route a finished import's notification links its failed rows to. Register it in the
 * routes file, inside the middleware group that authenticates your readers:
 *
 *     OrielImports::routes();
 *
 * A table on your own page answers three more, by the import action's key, which
 * `tableRoutes()` registers together.
 */
final class OrielImports
{
    public const string FAILED_ROWS_ROUTE = 'oriel.imports.failed-rows.download';

    public static function routes(string $path = 'oriel/imports/{import}/failed-rows/download'): Route
    {
        return RouteFacade::get($path, DownloadImportFailureCsv::class)->name(self::FAILED_ROWS_ROUTE);
    }

    /**
     * An import action's three routes for a table on an application's own page: its submit, its
     * file and its example file, by the action's key beneath `$uri`. They return a group so
     * middleware reaches all three. The table is rebuilt per request, as the routes of a
     * resource's list table rebuild theirs.
     *
     * @param  Closure(Request): Table  $table
     */
    public static function tableRoutes(string $uri, Closure $table, ?string $name = null): RouteGroup
    {
        $base = rtrim($uri, '/').'/{action}';

        $routes = new RouteGroup([
            '' => RouteFacade::post($base, fn (Request $request, string $action) => $table($request)->import($action, $request))
                ->withoutMiddleware(HandlePrecognitiveRequests::class),
            'upload' => RouteFacade::post($base.'/upload', fn (Request $request, string $action) => $table($request)->receiveImportUpload($action, $request)),
            'example' => RouteFacade::get($base.'/example', fn (Request $request, string $action) => $table($request)->importExample($action)),
        ]);

        return $name === null ? $routes : $routes->name($name);
    }
}
