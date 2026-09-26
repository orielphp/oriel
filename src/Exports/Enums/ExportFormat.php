<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports\Enums;

use Illuminate\Support\Facades\URL;
use Oriel\Oriel\Exports\Models\Export;
use Oriel\Oriel\Exports\OrielExports;
use Oriel\Oriel\Schema\Components\Action;

/** v5's two export formats. */
enum ExportFormat: string
{
    case Csv = 'csv';
    case Xlsx = 'xlsx';

    /** A toast's button for the file. */
    public function getDownloadNotificationAction(Export $export, string $authGuard): Action
    {
        return Action::make($this->getDownloadLabel())->url($this->getDownloadUrl($export, $authGuard))->openUrlInNewTab();
    }

    /** A signed link to the download route, so a stored notification can carry it out of the session. */
    public function getDownloadUrl(Export $export, string $authGuard): string
    {
        return URL::signedRoute(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => $authGuard, 'export' => $export->id, 'format' => $this->value], absolute: false);
    }

    public function getDownloadLabel(): string
    {
        return (string) trans('oriel::exports.notifications.completed.download_'.$this->value);
    }
}
