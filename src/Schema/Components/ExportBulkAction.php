<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Concerns\CanExportRecords;

/**
 * Exports the selected rows, resolved as every bulk action's selection is.
 *
 *     ExportBulkAction::make()->exporter(UserExporter::class)
 */
class ExportBulkAction extends BulkAction
{
    use CanExportRecords;

    /** Its own key beside ExportAction's, since a page's reactive modals are named by key. */
    public const string KEY = 'export-selected';

    #[\Override]
    protected static function instantiate(): static
    {
        return parent::instantiate()->key(self::KEY)->color('gray');
    }

    public function exportsSelection(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    #[\Override]
    protected function resolveProps(): array
    {
        $this->composeUnwiredExportSchema();

        return $this->withExportChrome(parent::resolveProps());
    }
}
