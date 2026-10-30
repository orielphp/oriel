<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports\Downloaders\Contracts;

use Oriel\Oriel\Imports\Models\Import;
use Symfony\Component\HttpFoundation\Response;

/**
 * The contract for the failed rows download, which an importer swaps in getFailedRowsDownloader().
 */
interface Downloader
{
    public function __invoke(Import $import): Response;
}
