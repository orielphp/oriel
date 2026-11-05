<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports\Downloaders;

use League\Csv\Writer;
use Oriel\Oriel\Imports\ContentGenerators\CsvImportFailureContentGenerator;
use Oriel\Oriel\Imports\Downloaders\Contracts\Downloader;
use Oriel\Oriel\Imports\Models\Import;
use SplTempFileObject;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The failed rows file: the refused rows as uploaded, with an error column. */
class CsvDownloader implements Downloader
{
    #[\Override]
    public function __invoke(Import $import): StreamedResponse
    {
        $csv = Writer::from(new SplTempFileObject);

        app(CsvImportFailureContentGenerator::class)($import, $csv);

        $name = trans('oriel::imports.failure_csv.file_name', [
            'import_id' => $import->id,
            'csv_name' => str_replace('.', '', pathinfo($import->file_name, PATHINFO_FILENAME)),
        ]);

        return response()->streamDownload(static function () use ($csv): void {
            echo $csv->toString();
        }, $name.'.csv', ['Content-Type' => 'text/csv']);
    }
}
