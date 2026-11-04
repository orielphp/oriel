<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports\Jobs;

use Carbon\CarbonInterface;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Expression;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Imports\Events\ImportChunkProcessed;
use Oriel\Oriel\Imports\Exceptions\RowImportFailedException;
use Oriel\Oriel\Imports\Importer;
use Oriel\Oriel\Imports\Models\Import;
use Throwable;

/**
 * Imports its rows as the uploader, in one transaction, and records each refused row with its
 * reason. The rows ride the payload, serialized with no classes allowed back.
 */
class ImportCsv implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public ?int $maxExceptions = 5;

    protected Importer $importer;

    /** @var list<array{data: array<string, mixed>, validation_error: ?string}> */
    protected array $failedRows = [];

    /**
     * @param  string  $rows  base64 of the serialized rows, each keyed by header
     * @param  array<string, string>  $columnMap
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        protected Import $import,
        protected string $rows,
        protected array $columnMap,
        protected array $options = [],
    ) {
        $this->importer = $this->import->getImporter($this->columnMap, $this->options);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return $this->importer->getJobMiddleware();
    }

    public function handle(): void
    {
        if ($this->batch()?->cancelled() === true) {
            return;
        }

        $user = $this->import->user;

        if (! $user instanceof Authenticatable) {
            return;
        }

        auth()->setUser($user);

        try {
            $rows = unserialize(base64_decode($this->rows, true) ?: '', ['allowed_classes' => false]);

            [$processed, $successful] = DB::transaction(function () use ($rows): array {
                $processed = 0;
                $successful = 0;

                foreach (is_array($rows) ? $rows : [] as $row) {
                    $successful += $this->importRow($row) ? 1 : 0;
                    $processed++;
                }

                $query = fn () => Import::query()->whereKey($this->import->id)->lockForUpdate();

                $query()->incrementEach(['processed_rows' => $processed, 'successful_rows' => $successful]);
                $query()->whereColumn('processed_rows', '>', 'total_rows')->update(['processed_rows' => new Expression('total_rows')]);
                $query()->whereColumn('successful_rows', '>', 'total_rows')->update(['successful_rows' => new Expression('total_rows')]);

                $this->import->failedRows()->createMany($this->failedRows);

                return [$processed, $successful];
            });

            $this->import->refresh();

            event(new ImportChunkProcessed($this->import, $this->columnMap, $this->options, $processed, $successful));
        } finally {
            auth()->forgetGuards();
        }
    }

    /** Whether the row imported; a failed row is logged with its reason, or with a null reason (and reported) for any other Throwable. */
    private function importRow(mixed $row): bool
    {
        $row = self::utf8(is_array($row) ? $row : []);

        try {
            ($this->importer)($row);

            return true;
        } catch (RowImportFailedException $exception) {
            $this->logFailedRow($row, $exception->getMessage());
        } catch (ValidationException $exception) {
            $this->logFailedRow($row, collect($exception->errors())->flatten()->implode(' '));
        } catch (Throwable $exception) {
            report($exception);

            $this->logFailedRow($row);
        }

        return false;
    }

    public function retryUntil(): ?CarbonInterface
    {
        return $this->importer->getJobRetryUntil();
    }

    /** @return int|list<int>|null */
    public function backoff(): int|array|null
    {
        return $this->importer->getJobBackoff();
    }

    /** @return list<string> */
    public function tags(): array
    {
        return $this->importer->getJobTags();
    }

    /** @param  array<string, mixed>  $data */
    protected function logFailedRow(array $data, ?string $validationError = null): void
    {
        $this->failedRows[] = ['data' => $this->withoutSensitiveColumns($data), 'validation_error' => $validationError];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutSensitiveColumns(array $data): array
    {
        foreach ($this->importer->getCachedColumns() as $column) {
            $header = $this->columnMap[$column->getName()] ?? null;

            if ($column->isSensitive() && is_string($header) && $header !== '') {
                unset($data[$header]);
            }
        }

        return $data;
    }

    /**
     * @param  array<mixed>  $row
     * @return array<string, mixed>
     */
    private static function utf8(array $row): array
    {
        $clean = [];

        foreach ($row as $key => $value) {
            $clean[(string) $key] = is_string($value) ? mb_convert_encoding($value, 'UTF-8', 'UTF-8') : $value;
        }

        return $clean;
    }
}
