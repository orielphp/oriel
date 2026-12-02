<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports\Http;

use Illuminate\Http\Request;
use Oriel\Oriel\Imports\Models\Import;
use Oriel\Oriel\Support\OwnedDownload;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only the import's own uploader downloads it, or whoever an ImportPolicy's view() lets; the
 * signed link names the guard the import was made under.
 */
final class DownloadImportFailureCsv
{
    public function __invoke(Request $request, string $import): Response
    {
        $model = OwnedDownload::authorize($request, Import::class, $import);

        return $model->importer::getFailedRowsDownloader()($model);
    }
}
