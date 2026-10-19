<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports\Jobs;

use AnourValar\EloquentSerialize\Facades\EloquentSerializeFacade;
use Carbon\CarbonInterface;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use League\Csv\Writer;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Models\Export;
use SplTempFileObject;
use Throwable;

/**
 * v5's chunk job: one CSV file of rows for its keys, the export's counts moved under a row lock. A
 * record that throws is reported and counted as processed but not successful.
 */
class ExportCsv implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public ?int $maxExceptions = 5;

    protected Exporter $exporter;

    /**
     * @param  list<int|string>  $records
     * @param  array<string, string>  $columnMap
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        protected Export $export,
        protected string $query,
        protected array $records,
        protected int $page,
        protected array $columnMap,
        protected array $options = [],
        protected ?string $csvDelimiter = null,
    ) {
        $this->exporter = $this->export->getExporter($this->columnMap, $this->options);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return $this->exporter->getJobMiddleware();
    }

    public function handle(): void
    {
        if ($this->batch()?->cancelled() === true) {
            return;
        }

        // Closures that read auth() see the reader who asked for the file.
        $user = $this->export->user;

        if ($user instanceof Authenticatable) {
            auth()->setUser($user);
        }

        try {
            $processed = 0;
            $successful = 0;

            $csv = Writer::from(new SplTempFileObject);
            $csv->setDelimiter($this->csvDelimiter ?? $this->exporter::getCsvDelimiter());

            /** @var Builder<Model> $query */
            $query = EloquentSerializeFacade::unserialize($this->query);

            foreach ($this->exporter->getCachedColumns() as $column) {
                $query = $column->applyEagerLoading($column->applyRelationshipAggregates($query));
            }

            foreach ($query->find($this->records) as $record) {
                try {
                    $csv->insertOne(($this->exporter)($record));
                    $successful++;
                } catch (Throwable $exception) {
                    report($exception);
                }

                $processed++;
            }

            $path = $this->export->getFileDirectory().DIRECTORY_SEPARATOR.str_pad((string) $this->page, 16, '0', STR_PAD_LEFT).'.csv';

            DB::transaction(function () use ($csv, $path, $processed, $successful): void {
                $export = $this->export::query()->whereKey($this->export->getKey());

                (clone $export)->lockForUpdate()->incrementEach([
                    'processed_rows' => $processed,
                    'successful_rows' => $successful,
                ]);

                (clone $export)->whereColumn('processed_rows', '>', 'total_rows')->lockForUpdate()->update(['processed_rows' => new Expression('total_rows')]);
                (clone $export)->whereColumn('successful_rows', '>', 'total_rows')->lockForUpdate()->update(['successful_rows' => new Expression('total_rows')]);

                $this->export->getFileDisk()->put($path, $csv->toString(), Filesystem::VISIBILITY_PRIVATE);
            });
        } finally {
            auth()->forgetGuards();
        }
    }

    public function retryUntil(): ?CarbonInterface
    {
        return $this->exporter->getJobRetryUntil();
    }

    /** @return int|list<int>|null */
    public function backoff(): int|array|null
    {
        return $this->exporter->getJobBackoff();
    }

    /** @return list<string> */
    public function tags(): array
    {
        return $this->exporter->getJobTags();
    }
}
