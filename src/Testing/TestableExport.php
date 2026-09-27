<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing;

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Exports\ExportColumn;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Models\Export;

/** v5's TestableExport: one record through the exporter, formatted as a file row. */
final class TestableExport
{
    public function __construct(
        private readonly Exporter $exporter,
    ) {}

    /**
     * The columns a reader gets without touching the picker unless a map says otherwise.
     *
     * @param  class-string<Exporter>  $exporter
     * @param  array<string, string>|null  $columnMap  column name => header
     * @param  array<string, mixed>  $options
     */
    public static function make(string $exporter, ?array $columnMap = null, array $options = [], ?Export $export = null): self
    {
        $export ??= new Export;
        $export->exporter = $exporter;

        $columnMap ??= collect($exporter::getVisibleColumns())
            ->filter(static fn (ExportColumn $column): bool => $column->isEnabledByDefault())
            ->mapWithKeys(static fn (ExportColumn $column): array => [$column->getName() => $column->getLabel()])
            ->all();

        return new self($export->getExporter($columnMap, $options));
    }

    /** @return list<mixed> */
    public function export(Model $record): array
    {
        return ($this->exporter)($record);
    }
}
