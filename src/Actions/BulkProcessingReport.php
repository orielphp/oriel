<?php

declare(strict_types=1);

namespace Oriel\Oriel\Actions;

use InvalidArgumentException;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * The arithmetic behind a bulk action's outcome (ADR-0080 D3): how many of the
 * selected records the handler actually processed, and what to tell the reader
 * when that is fewer than all of them.
 *
 * THIS IS THE PORT OF `reportBulkProcessingFailure()`, AND IT IS ALSO WHY THE
 * `Automatic success/failure notification` ROW REOPENS. ADR-0072 recorded that
 * the two are one v5 mechanism seen from two sides and must be weighed together
 * or not at all, so they are taken together here. v5's version lives inside its
 * own action pipeline: `reportBulkProcessingFailure()` decrements a count
 * (`InteractsWithSelectedRecords.php:139` at v5.8.1, called from eight sites
 * across the delete, force-delete, restore, detach and dissociate bulk
 * actions), and `Action::getStatus()` reads that count back to choose between
 * the success and failure notification.
 *
 * ORIEL CANNOT PUT IT THERE, and that has not changed: the bulk pipeline is the
 * application's route, which is the standing reason the automatic notification
 * was rejected. What HAS changed is the honesty of leaving the arithmetic
 * unshipped. `docs/06-actions.md` already taught it in prose — "the one line you
 * write in its place should count both sides if you want the same honesty" —
 * and prose is not a capability. So the counting and the status derivation ship
 * as a value the handler holds, and the handler still decides when to send.
 * That is the row's honest position: Oriel supplies the arithmetic and the
 * notification, the application invokes them.
 *
 * A handler reads:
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
 * `notify()` is the whole point: a partial outcome announces itself as a
 * partial outcome rather than as success, which is the defect v5's own count
 * exists to prevent and which a hand-rolled `->success()` reintroduces every
 * time. An application wanting its own words reads `status()` and builds its
 * own `Notification`.
 *
 * IMMUTABLE IN SPIRIT BUT COUNTED IN PLACE. `reportFailure()` mutates rather
 * than returning a new report, and that is deliberate against the usual
 * preference: it is called from inside a loop, once per failed record, and a
 * returning form would make forgetting to reassign a silent undercount — the
 * exact failure mode the class exists to prevent.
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

    /**
     * One record the handler could not process (v5's
     * `reportBulkProcessingFailure()`, same name and same per-record grain).
     */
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
     * v5's `Action::getStatus()` reading, ported: success only when every
     * selected record was processed.
     *
     * An EMPTY selection is Success rather than Failure, which matches v5's
     * arithmetic (`successfulSelectedRecordsCount === totalSelectedRecordsCount`
     * holds at nought equals nought) and is the right reading anyway: nothing
     * was asked for and nothing failed.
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
     * Sends the notification the status calls for, with the counts in it.
     *
     * The titles are node-owned chrome (ADR-0014) so they arrive in the
     * reader's locale, and each carries `:count` and `:total` because a partial
     * outcome that does not say how partial is barely better than a bare
     * success. Pass a title to override any of the three.
     */
    public function notify(?string $success = null, ?string $partial = null, ?string $failure = null): void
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

        $notification->send();
    }
}
