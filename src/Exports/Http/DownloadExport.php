<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports\Http;

use Illuminate\Http\Request;
use Oriel\Oriel\Exports\Enums\ExportFormat;
use Oriel\Oriel\Exports\Models\Export;
use Oriel\Oriel\Support\OwnedDownload;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Only the export's own reader downloads it, or whoever an ExportPolicy's view() lets; the signed
 * link names the guard the export was made under.
 */
final class DownloadExport
{
    public function __invoke(Request $request, string $export): Response
    {
        $model = OwnedDownload::authorize($request, Export::class, $export);

        $format = $request->query('format');
        $format = is_string($format) ? ExportFormat::tryFrom($format) : null;

        abort_unless($format !== null && in_array($format, $model->getExporter([], [])->getFormats(), true), 404);

        $disk = $model->getFileDisk();
        $directory = $model->getFileDirectory();

        abort_unless($disk->exists($directory), 404);

        if ($format === ExportFormat::Xlsx) {
            $path = $directory.DIRECTORY_SEPARATOR.$model->file_name.'.xlsx';

            abort_unless($disk->exists($path), 404);

            return $disk->download($path);
        }

        return new StreamedResponse(function () use ($disk, $directory): void {
            $files = array_filter($disk->files($directory), static fn (string $file): bool => str_ends_with($file, '.csv') && ! str_ends_with($file, 'headers.csv'));
            sort($files);

            foreach ([$directory.DIRECTORY_SEPARATOR.'headers.csv', ...$files] as $file) {
                $stream = $disk->readStream($file) ?? throw new RuntimeException(sprintf('The export file %s cannot be read.', $file));
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => sprintf('attachment; filename="%s.csv"', $model->file_name),
        ]);
    }
}
