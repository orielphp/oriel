<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports\ContentGenerators;

use League\Csv\Bom;
use League\Csv\Writer;
use Oriel\Oriel\Exports\ExportColumn;
use Oriel\Oriel\Imports\Models\FailedImportRow;
use Oriel\Oriel\Imports\Models\Import;

/**
 * Writes the failed rows file. With the importer's preventFormulaInjection() on, every cell passes
 * the export column's own neutralization, so both files follow one rule.
 */
class CsvImportFailureContentGenerator
{
    public function __invoke(Import $import, Writer $csv): void
    {
        $csv->setOutputBOM(Bom::Utf8);

        if ($import->importer::shouldPreventFormulaInjection()) {
            $csv->addFormatter(static fn (array $record): array => array_map(ExportColumn::neutralizeFormula(...), $record));
        }

        $first = $import->failedRows()->first();

        $csv->insertOne([...($first instanceof FailedImportRow ? array_keys($first->data) : []), trans('oriel::imports.failure_csv.error_header')]);

        $import->failedRows()->lazyById(100)->each(static function (FailedImportRow $row) use ($csv): void {
            $csv->insertOne([...array_values($row->data), $row->validation_error ?? trans('oriel::imports.failure_csv.system_error')]);
        });
    }
}
