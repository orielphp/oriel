<?php

declare(strict_types=1);

namespace Oriel\Oriel\Actions;

use InvalidArgumentException;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * The arithmetic behind a bulk action's outcome: how many selected records the handler processed,
 * and what to tell the reader when that is fewer than all of them. v5 keeps this inside its own
 * action pipeline (`reportBulkProcessingFailure()` decrements a count `Action::getStatus()` reads
 * back); here the bulk pipeline is the application's route, so the count ships as a value the
 * handler holds, and the handler decides when to send.
 *
 *     $report = BulkProcessingReport::for(count($keys));
 *
 *     foreach ($records as $record) {
 *         if (! $record->restore()) {
 *             $report->reportFailure();
 *         }
 *     }
 *
 *     $report->notify();
 *
 * reportFailure() counts in place rather than returning a new report: it runs once per failed
 * record inside a loop, where a returning form would turn a forgotten reassignment into a silent
 * undercount.
 */
final class BulkProcessingReport
{
    use ResolvesChrome;

    private int $failed = 0;

    private function __construct(private readonly int $total)
    {
        if ($total < 0) {
            throw new InvalidArgumentException('A bulk processing report needs a non-negative total.');
        }
    }

    /** @param  int  $total  How many records the reader selected. */
    public static function for(int $total): self
    {
        return new self($total);
    }

    /** One record the handler could not process, v5's `reportBulkProcessingFailure()`. */
    public function reportFailure(int $records = 1): self
    {
        if ($records < 1) {
            throw new InvalidArgumentException('A reported failure covers at least one record.');
        }

        $this->failed += $records;

        if ($this->failed > $this->total) {
            throw new InvalidArgumentException(sprintf(
                'More failures were reported (%d) than records were selected (%d), so the report no longer describes the operation.',
                $this->failed,
                $this->total,
            ));
        }

        return $this;
    }

    public function total(): int
    {
        return $this->total;
    }

    public function failed(): int
    {
        return $this->failed;
    }

    public function succeeded(): int
    {
        return $this->total - $this->failed;
    }

    /**
     * v5's `Action::getStatus()`: success only when every selected record was processed. An empty
     * selection is Success, as v5's nought-equals-nought arithmetic gives.
     */
    public function status(): BulkProcessingStatus
    {
        return match (true) {
            $this->failed === 0 => BulkProcessingStatus::Success,
            $this->failed >= $this->total => BulkProcessingStatus::Failure,
            default => BulkProcessingStatus::Partial,
        };
    }

    /**
     * Sends the notification the status calls for. Each title carries `:count` and `:total`,
     * because a partial outcome that does not say how partial is barely better than a bare
     * success. Pass a title to override any of the three.
     */
    public function notify(?string $success = null, ?string $partial = null, ?string $failure = null): void
    {
        $this->notification($success, $partial, $failure)->send();
    }

    /** notify()'s notification, unsent, for a body, an action or a duration of your own. */
    public function notification(?string $success = null, ?string $partial = null, ?string $failure = null): Notification
    {
        $replace = ['count' => $this->succeeded(), 'total' => $this->total];

        $notification = Notification::make();

        match ($this->status()) {
            BulkProcessingStatus::Success => $notification
                ->title($success ?? self::chrome('resources.bulk_processed', $replace))
                ->success(),
            BulkProcessingStatus::Partial => $notification
                ->title($partial ?? self::chrome('resources.bulk_processed_partial', $replace))
                ->warning(),
            BulkProcessingStatus::Failure => $notification
                ->title($failure ?? self::chrome('resources.bulk_processed_none', $replace))
                ->danger(),
        };

        return $notification;
    }
}
