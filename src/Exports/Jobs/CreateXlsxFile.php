<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\File;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use League\Csv\Reader;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Models\Export;
use RuntimeException;

/** v5's XLSX job: one workbook built from the header file and the chunk files, in page order. */
class CreateXlsxFile implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public ?int $tries = 3;

    public ?int $maxExceptions = 0;

    /** @var list<int> */
    public array $backoff = [30, 60, 300];

    protected Exporter $exporter;

    /**
     * @param  array<string, string>  $columnMap
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        protected Export $export,
        protected array $columnMap,
        protected array $options = [],
        protected ?string $csvDelimiter = null,
    ) {
        $this->exporter = $this->export->getExporter($this->columnMap, $this->options);
    }

    public function handle(): void
    {
        $disk = $this->export->getFileDisk();
        $directory = $this->export->getFileDirectory();
        $options = $this->exporter->getXlsxWriterOptions();
        $writer = $options === null ? new Writer : new Writer($options);
        $temporary = tempnam(sys_get_temp_dir(), 'oriel-export') ?: throw new RuntimeException('No temporary file for the XLSX export.');

        $writer->openToFile($temporary);
        $this->exporter->configureXlsxWriterAfterOpen($writer);

        $write = function (string $file, ?Style $style, callable $makeRow) use ($disk, $writer): void {
            $stream = $disk->readStream($file) ?? throw new RuntimeException(sprintf('The export file %s cannot be read.', $file));
            $reader = Reader::from($stream);
            $reader->setDelimiter($this->csvDelimiter ?? $this->exporter::getCsvDelimiter());

            foreach ($reader->getRecords() as $values) {
                /** @var Row $row */
                $row = $makeRow(array_values($values), $style);
                $writer->addRow($row);
            }
        };

        $cellStyle = $this->exporter->getXlsxCellStyle();

        $write($directory.DIRECTORY_SEPARATOR.'headers.csv', $this->exporter->getXlsxHeaderCellStyle() ?? $cellStyle, $this->exporter->makeXlsxHeaderRow(...));

        $files = array_filter($disk->files($directory), static fn (string $file): bool => str_ends_with($file, '.csv') && ! str_ends_with($file, 'headers.csv'));
        sort($files);

        foreach ($files as $file) {
            $write($file, $cellStyle, $this->exporter->makeXlsxRow(...));
        }

        $this->exporter->configureXlsxWriterBeforeClose($writer);
        $writer->close();

        $disk->putFileAs($directory, new File($temporary), "{$this->export->file_name}.xlsx", Filesystem::VISIBILITY_PRIVATE);

        unlink($temporary);
    }
}
