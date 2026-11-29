<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Oriel\Oriel\Exports\Enums\ExportFormat;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Models\Export;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;

/**
 * The last job: marks the export complete and notifies its reader, with a download link per
 * format unless every row failed. A synchronous export notifies through the session, persistently,
 * since the reader is still on the page; a queued one through the database.
 */
class ExportCompletion implements ShouldQueue
{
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
     * @param  list<ExportFormat>  $formats
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        protected Export $export,
        protected array $columnMap,
        protected array $formats,
        protected array $options,
        protected string $authGuard,
    ) {
        $this->exporter = $this->export->getExporter($this->columnMap, $this->options);
    }

    public function handle(): void
    {
        $this->export->touch('completed_at');

        $user = $this->export->user;

        if (! $user instanceof Authenticatable) {
            return;
        }

        $failed = $this->export->getFailedRowsCount();
        $synchronous = $this->connection === 'sync' || ($this->connection === null && config('queue.default') === 'sync');

        $notification = Notification::make()
            ->title($this->exporter::getCompletedNotificationTitle($this->export))
            ->body($this->exporter::getCompletedNotificationBody($this->export));

        $notification = match (true) {
            $failed === 0 => $notification->success(),
            $failed < $this->export->total_rows => $notification->warning(),
            default => $notification->danger(),
        };

        // A toast carries the buttons. A stored notification carries v5's buttons, marking it read,
        // for the shell's panel (ADR-0169), and the same files as data for a table reader.
        if ($failed < $this->export->total_rows) {
            $actions = array_map(fn (ExportFormat $format) => $format->getDownloadNotificationAction($this->export, $this->authGuard), $this->formats);

            $synchronous
                ? $notification->actions($actions)
                : $notification->actions(array_map(static fn (Action $action): Action => $action->markAsRead(), $actions))
                    ->downloads(array_map(fn (ExportFormat $format): array => ['label' => $format->getDownloadLabel(), 'url' => $format->getDownloadUrl($this->export, $this->authGuard)], $this->formats));
        }

        $notification = $this->exporter::modifyCompletedNotification($synchronous ? $notification->persistent() : $notification, $this->export);

        if ($synchronous) {
            $notification->send();

            return;
        }

        $notification->sendToDatabase($user);
    }
}
