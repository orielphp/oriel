<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Oriel\Oriel\Exports\Http\DownloadExport;

/**
 * The download route a finished export's notification links to. Register it in the routes file,
 * inside the middleware group that authenticates your readers:
 *
 *     OrielExports::routes();
 */
final class OrielExports
{
    public const string DOWNLOAD_ROUTE = 'oriel.exports.download';

    public static function routes(string $path = 'oriel/exports/{export}/download'): Route
    {
        return RouteFacade::get($path, DownloadExport::class)->name(self::DOWNLOAD_ROUTE);
    }
}
