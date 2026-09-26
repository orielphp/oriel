<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Oriel\Oriel\Imports\Models\Import;

final class ImportChunkProcessed
{
    use Dispatchable;

    /**
     * @param  array<string, string>  $columnMap
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        private readonly Import $import,
        private readonly array $columnMap,
        private readonly array $options,
        private readonly int $processedRows,
        private readonly int $successfulRows,
    ) {}

    public function getImport(): Import
    {
        return $this->import;
    }

    /** @return array<string, string> */
    public function getColumnMap(): array
    {
        return $this->columnMap;
    }

    /** @return array<string, mixed> */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function getProcessedRows(): int
    {
        return $this->processedRows;
    }

    public function getSuccessfulRows(): int
    {
        return $this->successfulRows;
    }
}
