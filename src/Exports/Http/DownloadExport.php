<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports\Http;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Oriel\Oriel\Exports\Enums\ExportFormat;
use Oriel\Oriel\Exports\Models\Export;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * v5's download controller. Only the export's own reader downloads it, or whoever an ExportPolicy's
 * view() lets; the signed link names the guard the export was made under.
 */
final class DownloadExport
{
    public function __invoke(Request $request, string $export): Response
    {
        $guard = $request->hasValidSignature(absolute: false) ? $request->query('authGuard') : null;
        $auth = auth(is_string($guard) ? $guard : null);

        abort_unless($auth->check(), 401);

        $user = $auth->user();
        $model = Export::query()->findOrFail($export);

        $policy = Gate::getPolicyFor($model);

        if (is_object($policy) && method_exists($policy, 'view')) {
            Gate::forUser($user)->authorize('view', $model);
        } else {
            // v5's is(): the owner's model and table as well as its key, so another guard's user
            // holding the same id is not the owner.
            abort_unless($user instanceof Model && $model->user()->is($user), 403);
        }

        $format = ExportFormat::tryFrom((string) $request->query('format'));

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
