<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Concerns\CanExportRecords;

/**
 * v5's ExportAction: exports the table's rows as the reader sees them, searched, filtered and
 * sorted. Its submit carries the page's query string so the export route reads that state.
 *
 *     ExportAction::make()->exporter(UserExporter::class)
 */
class ExportAction extends Action
{
    use CanExportRecords;

    /** v5's getDefaultName(). */
    public const string KEY = 'export';

    protected static function instantiate(): static
    {
        return parent::instantiate()->key(self::KEY)->color('gray');
    }

    /** @return array<string, mixed> */
    protected function resolveProps(): array
    {
        $this->composeUnwiredExportSchema();

        return [...$this->withExportChrome(parent::resolveProps()), 'carriesTableState' => true];
    }
}
