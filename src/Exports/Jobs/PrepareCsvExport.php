<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports\Jobs;

use AnourValar\EloquentSerialize\Facades\EloquentSerializeFacade;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use League\Csv\Bom;
use League\Csv\Writer;
use Oriel\Oriel\Exports\ExportColumn;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Models\Export;
use SplTempFileObject;

/**
 * v5's first job: writes the header row (a label the reader typed is neutralized as a formula, whatever
 * a column opts into), then splits the query's keys into chunks, each a job in
 * the batch, in the query's own order.
 */
class PrepareCsvExport implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public ?int $tries = 1;

    public ?int $maxExceptions = 0;

    protected Exporter $exporter;

    /**
     * @param  array<string, string>  $columnMap
     * @param  array<string, mixed>  $options
     * @param  list<int|string>|null  $records  a selection's keys, which replace the query's
     */
    public function __construct(
        protected Export $export,
        protected string $query,
        protected array $columnMap,
        protected array $options = [],
        protected int $chunkSize = 100,
        protected ?array $records = null,
        protected ?string $csvDelimiter = null,
    ) {
        $this->exporter = $this->export->getExporter($this->columnMap, $this->options);
    }

    public function handle(): void
    {
        if ($this->batch()?->cancelled() === true) {
            return;
        }

        $csv = Writer::from(new SplTempFileObject);
        $csv->setOutputBOM(Bom::Utf8);
        $csv->setDelimiter($this->csvDelimiter ?? $this->exporter::getCsvDelimiter());
        $csv->insertOne(array_map(ExportColumn::neutralizeFormula(...), array_values($this->columnMap)));

        $this->export->getFileDisk()->put($this->export->getFileDirectory().DIRECTORY_SEPARATOR.'headers.csv', $csv->toString(), Filesystem::VISIBILITY_PRIVATE);

        // The loaded user relation stays out of the chunk jobs' payloads, which may not serialize.
        $this->export->unsetRelation('user');

        $page = 1;
        $totalRows = 0;

        $dispatch = function (array $records) use (&$page, &$totalRows): void {
            $records = array_slice($records, 0, max(0, $this->export->total_rows - $totalRows));

            if ($records === []) {
                return;
            }

            $jobs = [];

            foreach (array_chunk($records, max(1, $this->chunkSize)) as $chunk) {
                $jobs[] = new ExportCsv($this->export, $this->query, $chunk, $page++, $this->columnMap, $this->options, $this->csvDelimiter);
            }

            $this->batch()?->add($jobs);
            $totalRows += count($records);
        };

        if ($this->records !== null) {
            $dispatch($this->records);

            return;
        }

        /** @var Builder<Model> $query */
        $query = EloquentSerializeFacade::unserialize($this->query);
        $keyName = $query->getModel()->getKeyName();
        $qualifiedKeyName = $query->getModel()->getQualifiedKeyName();
        $baseQuery = $query->toBase();
        $orders = $baseQuery->orders ?? [];
        $keyFirst = in_array($orders[0]['column'] ?? null, [$keyName, $qualifiedKeyName], true);

        // Ordered by something other than the key: chunked in that order. Ordered by the key or
        // not at all: walked by key, the cheaper walk.
        if ((count($orders) === 1 && ! $keyFirst) || count($orders) > 1) {
            $baseQuery->chunk($this->chunkSize, static fn (Collection $rows) => $dispatch(Arr::pluck($rows->all(), $keyName)));

            return;
        }

        $baseQuery
            ->select([$qualifiedKeyName])
            ->orderedChunkById(
                $this->chunkSize * 10,
                static fn (Collection $rows) => $dispatch(Arr::pluck($rows->all(), $keyName)),
                column: $qualifiedKeyName,
                alias: $keyName,
                descending: ($orders[0]['direction'] ?? 'asc') === 'desc',
            );
    }
}
