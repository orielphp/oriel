<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Oriel\Oriel\Imports\Http\DownloadImportFailureCsv;

/**
 * The download route a finished import's notification links its failed rows to. Register it in the
 * routes file, inside the middleware group that authenticates your readers:
 *
 *     OrielImports::routes();
 */
final class OrielImports
{
    public const string FAILED_ROWS_ROUTE = 'oriel.imports.failed-rows.download';

    public static function routes(string $path = 'oriel/imports/{import}/failed-rows/download'): Route
    {
        return RouteFacade::get($path, DownloadImportFailureCsv::class)->name(self::FAILED_ROWS_ROUTE);
    }
}
