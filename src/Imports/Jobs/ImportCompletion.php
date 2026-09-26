<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Number;
use Oriel\Oriel\Imports\Events\ImportCompleted;
use Oriel\Oriel\Imports\Models\Import;
use Oriel\Oriel\Imports\OrielImports;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;

/**
 * v5's batch `finally`, as a job chained after the batch as the export's completion is: marks the
 * import complete and notifies its uploader, with a signed link to the failed rows when any
 * failed. A synchronous import notifies through the session, persistently; a queued one through
 * the database, the link stored as data since a stored notification carries no actions.
 */
class ImportCompletion implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public ?int $tries = 1;

    public ?int $maxExceptions = 0;

    /**
     * @param  array<string, string>  $columnMap
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        protected Import $import,
        protected array $columnMap,
        protected array $options,
        protected string $authGuard,
    ) {}

    public function handle(): void
    {
        $this->import->touch('completed_at');

        event(new ImportCompleted($this->import, $this->columnMap, $this->options));

        $user = $this->import->user;

        if (! $user instanceof Authenticatable) {
            return;
        }

        $importer = $this->import->getImporter($this->columnMap, $this->options);
        $failed = $this->import->getFailedRowsCount();
        $synchronous = $this->connection === 'sync' || ($this->connection === null && config('queue.default') === 'sync');

        $notification = Notification::make()
            ->title($importer::getCompletedNotificationTitle($this->import))
            ->body($importer::getCompletedNotificationBody($this->import));

        $notification = match (true) {
            $failed === 0 => $notification->success(),
            $failed < $this->import->total_rows => $notification->warning(),
            default => $notification->danger(),
        };

        if ($failed > 0) {
            $label = trans_choice('oriel::imports.notifications.completed.download_failed_rows_csv', $failed, ['count' => Number::format($failed)]);
            $url = URL::signedRoute(OrielImports::FAILED_ROWS_ROUTE, ['authGuard' => $this->authGuard, 'import' => $this->import->id], absolute: false);

            $synchronous
                ? $notification->actions([Action::make($label)->url($url)->color('danger')->openUrlInNewTab()])
                : $notification->downloads([['label' => $label, 'url' => $url]]);
        }

        $notification = $importer::modifyCompletedNotification($synchronous ? $notification->persistent() : $notification, $this->import);

        if ($synchronous) {
            $notification->send();

            return;
        }

        $notification->sendToDatabase($user);
    }
}
